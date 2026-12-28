<?php
/** Import des fichiers : rapports Migration / P1 / BTE / WSF et Données Zouheir. */
declare(strict_types=1);

/** Colonnes servant de clé unique, par ordre de priorité. */
const COLONNES_CLE = ['Idnt Fyt', 'FYT', 'Idnt Rdv', 'Id Actv Agg', 'Numero Ic', 'Numero Gir',
    'ID Externe', 'ID_FYT', 'ID_RDV', 'ID_ACTV_AGG', 'Numéro de rendez-vous'];

/** Rapport => table, feuilles Excel préférées, colonne du fichier => [colonne MySQL, type]. */
const RAPPORTS = [
    'mig' => ['table' => 'mig_cr', 'feuilles' => ['mig'], 'colonnes' => [
        'chargé' => ['charge', 'texte'], 'Code Departement' => ['code_departement', 'entier'],
        'Statut CR' => ['statut_cr', 'texte'], 'STTT_TECNOW' => ['sttt_tecnow', 'texte'],
        'TYPE_COMMANDE_MKT' => ['type_commande_mkt', 'texte'], 'Date Rdv Racc' => ['date_rdv_racc', 'date']]],
    'p1' => ['table' => 'p1_cr', 'feuilles' => ['p1'], 'colonnes' => [
        'chargé' => ['charge', 'texte'], 'Code postal' => ['code_postal', 'texte'], 'Statut' => ['statut', 'texte'],
        "Début de la fenêtre d'arrivée" => ['debut_fenetre_arrivee', 'date'],
        'Début planifié' => ['debut_planifie', 'date']]],
    'bte' => ['table' => 'bte_cr', 'feuilles' => ['data'], 'colonnes' => [
        'BTE/WSF' => ['bte_wsf', 'texte'], 'Code département' => ['code_departement', 'entier'],
        'Statut Rdv Tecnow' => ['statut_rdv_tecnow', 'texte'],
        "Semaine validation CR & RDV d'interv" => ['semaine_validation', 'texte'],
        "Date validation CR & RDV d'interv" => ['date_validation', 'date']]],
    'wsf' => ['table' => 'wsf_cr', 'feuilles' => ['GEM BTE', 'Transfo BTE'], 'colonnes' => [
        'chargé' => ['charge', 'texte'], 'Departement' => ['departement', 'entier'],
        'Type Entreprise' => ['type_entreprise', 'texte'], 'Statut Wo' => ['statut_wo', 'texte'],
        'Statut Rdv' => ['statut_rdv', 'texte'], 'Taux déclenchement GEM' => ['taux_declenchement_gem', 'entier'],
        'semaine' => ['semaine', 'entier'], 'Dat Heur Debt Plnn' => ['date_debut_plnn', 'date']]],
];

// --------------------------------------------------------------------------
// Fichier envoyé
// --------------------------------------------------------------------------
/** Contrôle le fichier reçu et le décompresse si besoin. @return array{0:string,1:string} chemin, nom */
function fichier_recu(bool $verifierExtension = true): array
{
    $f = $_FILES['file'] ?? null;
    $max = env_int('MAX_UPLOAD_MB', 100);
    if ($f === null || is_array($f['error'])) {
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && $f === null) {
            throw new ErreurHttp(413, 'Fichier trop volumineux pour le serveur (réglage post_max_size de PHP).');
        }
        throw new ErreurHttp(422, 'Aucun fichier reçu.');
    }
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || $f['size'] > $max * 1048576) {
        throw new ErreurHttp(413, "Fichier trop volumineux (maximum $max Mo après compression). "
            . "Découpez-le par mois ou contactez l'administrateur.");
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new ErreurHttp(400, "Le fichier n'a pas été reçu en entier. Réessayez.");
    }
    if ($verifierExtension && !in_array(strtolower(strrchr($f['name'], '.') ?: ''), EXTENSIONS_IMPORT, true)) {
        throw new ErreurHttp(400, 'Extension non supportée. Autorisées : ' . implode(', ', EXTENSIONS_IMPORT));
    }
    return [decompresser($f['tmp_name']), $f['name']];
}

/** Le navigateur compresse les gros fichiers en gzip avant l'envoi. */
function decompresser(string $chemin): string
{
    if (file_get_contents($chemin, false, null, 0, 2) !== "\x1f\x8b") {
        return $chemin;
    }
    $max = env_int('MAX_DECOMPRESSED_MB', 600);
    $sortie = tempnam(sys_get_temp_dir(), 'mig');
    register_shutdown_function(function () use ($sortie) {
        @unlink($sortie);
    });
    $in = gzopen($chemin, 'rb');
    $out = fopen($sortie, 'wb');
    $total = 0;
    while (!gzeof($in)) {
        $bloc = gzread($in, 1048576);
        if ($bloc === false) {
            throw new ErreurMetier('Fichier compressé illisible.');
        }
        $total += strlen($bloc);
        if ($total > $max * 1048576) {
            throw new ErreurHttp(413, "Fichier trop volumineux une fois décompressé (plus de $max Mo).");
        }
        fwrite($out, $bloc);
    }
    gzclose($in);
    fclose($out);
    return $sortie;
}

/** Valeur d'une cellule telle qu'elle est stockée en JSON. @param mixed $v @return mixed */
function valeur_json($v)
{
    if (is_string($v)) {
        return isset($v[0]) && $v[0] === "\0" ? texte($v) : $v;
    }
    return is_float($v) && !is_finite($v) ? texte_nombre($v) : $v;
}

/** Journalise un import : en cas d'échec, la raison est gardée dans import_log. */
function avec_journal(int $userId, string $type, string $nom, callable $import): array
{
    $id = inserer('import_log', ['user_id' => $userId, 'report_type' => $type, 'file_name' => mb_substr($nom, 0, 255),
        'nb_rows_source' => 0, 'nb_rows_new' => 0, 'nb_rows_updated' => 0, 'imported_at' => maintenant()]);
    try {
        $extra = $import($id);
    } catch (Throwable $e) {
        requete('UPDATE import_log SET error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 1000), $id]);
        throw $e;
    }
    $l = ligne('SELECT * FROM import_log WHERE id = ?', [$id]);
    return ['import_id' => $id, 'report_type' => $l['report_type'], 'file_name' => $l['file_name'],
        'nb_rows_source' => (int) $l['nb_rows_source'], 'nb_rows_new' => (int) $l['nb_rows_new'],
        'nb_rows_updated' => (int) $l['nb_rows_updated'], 'imported_at' => iso($l['imported_at'])] + $extra;
}

// --------------------------------------------------------------------------
// Rapports Migration / P1 / BTE / WSF : ajout ou mise à jour par clé
// --------------------------------------------------------------------------
function importer_rapport(string $type, string $chemin, string $nom, int $userId): array
{
    return avec_journal($userId, $type, $nom, function (int $id) use ($type, $chemin) {
        $r = RAPPORTS[$type];
        $t = lire_fichier($chemin, $r['feuilles']);
        $cles = [];
        foreach (COLONNES_CLE as $c) {
            if (($i = $t->position($c)) !== null) {
                $cles[] = $i;
            }
        }
        $cle = function (array $l) use ($cles): string {
            foreach ($cles as $i) {
                if ($l[$i] !== null) {
                    return rogner(texte($l[$i]));
                }
            }
            return '';
        };
        // 1re lecture : pour une clé répétée, seule la dernière ligne compte.
        $derniere = [];
        foreach ($t->lignes() as $n => $l) {
            $k = $cle($l);
            if ($k !== '') {
                $derniere["k$k"] = $n;
            }
        }
        $connues = [];
        $exclues = array_flip(['Idnt Fyt', 'Idnt Rdv']);
        foreach ($r['colonnes'] as $c => [$sql, $genre]) {
            $exclues[$c] = true;
            $connues[$sql] = [$t->position($c), $genre];
        }
        $extras = [];
        foreach ($t->colonnes as $i => $c) {
            if (!isset($exclues[$c])) {
                $extras[$i] = $c;
            }
        }
        $cols = array_keys($connues);
        if ($type === 'p1') {
            $cols[] = 'departement';
        }
        $cols = array_merge(['uk_key'], $cols, ['raw_extra', 'first_seen_at', 'last_updated_at', 'last_import_id']);
        $maj = [];
        foreach ($cols as $c) {
            if ($c !== 'uk_key' && $c !== 'first_seen_at') {
                $maj[] = "`$c` = VALUES(`$c`)";
            }
        }
        transaction(function () use ($t, $r, $type, $id, $cle, $derniere, $connues, $extras, $cols, $maj) {
            $existants = 0;
            foreach (array_chunk(array_keys($derniere), 500) as $lot) {
                $lot = array_map(function ($k) {
                    return substr($k, 1);
                }, $lot);
                foreach (colonne("SELECT uk_key FROM `{$r['table']}` WHERE uk_key IN (" . marqueurs(count($lot)) . ')', $lot) as $k) {
                    $existants += isset($derniere["k$k"]) ? 1 : 0;
                }
            }
            $ins = new InsertionParLots($r['table'], $cols, ' ON DUPLICATE KEY UPDATE ' . implode(', ', $maj));
            $date = maintenant();
            foreach ($t->lignes() as $n => $l) {
                $k = $cle($l);
                if ($k === '' || $derniere["k$k"] !== $n) {
                    continue;
                }
                $v = [$k];
                $cp = null;
                foreach ($connues as $sql => [$i, $genre]) {
                    $x = $i === null ? null : $l[$i];
                    $x = $genre === 'texte' ? texte_ou_null($x) : ($genre === 'entier' ? entier($x) : lire_date($x));
                    if ($sql === 'code_postal') {
                        $cp = $x;
                    }
                    $v[] = $x;
                }
                if ($type === 'p1') {
                    $v[] = dept_depuis_cp($cp);
                }
                $autres = [];
                foreach ($extras as $i => $c) {
                    if ($l[$i] !== null) {
                        $autres[$c] = valeur_json($l[$i]);
                    }
                }
                array_push($v, objet_json($autres), $date, $date, $id);
                $ins->ajouter($v);
            }
            $ins->vider();
            requete('UPDATE import_log SET nb_rows_source = ?, nb_rows_new = ?, nb_rows_updated = ? WHERE id = ?',
                [$t->nb, count($derniere) - $existants, $existants, $id]);
        });
        return [];
    });
}

// --------------------------------------------------------------------------
// Données Zouheir : un import remplace uniquement les mois présents dans le fichier
// --------------------------------------------------------------------------
/** Mois d'une valeur « Début planifié » : date Excel, numéro de série, texte français ou ISO. @param mixed $v */
function mois_debut_planifie($v): ?string
{
    if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^\s*\d{5}([.,]\d+)?\s*$/', $v))) {
        $n = is_string($v) ? (float) str_replace(',', '.', trim($v)) : (float) $v;
        return $n >= 1 && $n < 2958466 ? substr(date_excel($n), 0, 7) : null;
    }
    $d = lire_date($v, is_string($v) && preg_match('~^\s*\d{1,2}/\d{1,2}/\d{4}~', $v) === 1);
    return $d === null ? null : substr($d, 0, 7);
}

/** Vérifie les colonnes d'une source complémentaire avant tout remplacement. */
function verifier_colonnes_requises(array $source, Tableau $t, string $fin): void
{
    $absentes = array_filter($source['colonnes_requises'] ?? [], function ($c) use ($t) {
        return $t->positionNormalisee($c) === null;
    });
    if ($absentes) {
        throw new ErreurMetier("{$source['court']} : colonnes attendues " . implode(', ', $source['colonnes_requises'])
            . ' (manquantes : ' . implode(', ', $absentes) . ")$fin");
    }
}

/**
 * Règle donnant le mois de chaque ligne : fonction(ligne) → « AAAA-MM » ou null.
 * Contrôle aussi la structure du fichier.
 */
function regle_du_mois(string $slot, Tableau $t, ?string $moisChoisi): callable
{
    $source = SOURCES[$slot];
    $fixe = function () use ($moisChoisi) {
        return $moisChoisi;
    };
    if ($slot === 'prime_p1_p2') {
        analyser_p1_p2(jeu_depuis_tableau($t), null);
        $i = $t->positionNormalisee('Début planifié');
        if ($i !== null) {
            if ($moisChoisi !== null) {
                throw new ErreurMetier('Performance P1 contient des dates « Début planifié » : '
                    . 'le mois est calculé pour chaque ligne. Ne choisissez pas '
                    . 'un mois manuel pour ce fichier multi-mois.');
            }
            return function (array $l) use ($i) {
                return mois_debut_planifie($l[$i]);
            };
        }
        if (!est_mois($moisChoisi)) {
            throw new ErreurMetier('Performance P1 : colonne « Début planifié » absente. '
                . 'Pour un fichier mono-mois, choisissez « Prime — Taux P1 / P2 » '
                . 'et son mois dans Données Zouheir.');
        }
        return $fixe;
    }
    if ($slot === 'prime_gem_nok') {
        analyser_gem(jeu_depuis_tableau($t), null);
        if (!est_mois($moisChoisi)) {
            throw new ErreurMetier("Prime — GEM NOK : choisissez le type d'import « Prime — GEM NOK » "
                . 'et un mois valide (AAAA-MM) dans Données Zouheir.');
        }
        return $fixe;
    }
    if (!empty($source['mois_a_choisir'])) {
        verifier_colonnes_requises($source, $t, '.');
        if (!est_mois($moisChoisi)) {
            throw new ErreurMetier("{$source['court']} : ce fichier ne contient pas de date. Choisissez le type "
                . "« {$source['court']} » et le mois à importer.");
        }
        return $fixe;
    }
    if ($moisChoisi !== null) {
        throw new ErreurMetier('Le mois explicite est réservé aux imports sans date (Prime, Pénalités, Taux déclenché).');
    }
    verifier_colonnes_requises($source, $t, ". Aucune donnée n'a été remplacée.");
    $voulue = mb_strtolower(preg_replace('/\s+/u', ' ', $source['colonne_mois'] ?? ''));
    foreach ($t->colonnes as $i => $c) {
        if ($voulue !== '' && mb_strtolower(trim(preg_replace('/\s+/u', ' ', $c))) === $voulue) {
            return function (array $l) use ($i) {
                return lire_mois($l[$i]);
            };
        }
    }
    return function () {
        return null;
    };
}

function importer_zouhir(string $chemin, string $nom, int $userId, ?string $slotChoisi, ?string $moisChoisi): array
{
    return avec_journal($userId, 'zouhir:detecting', $nom, function (int $id) use ($chemin, $nom, $slotChoisi, $moisChoisi) {
        $t = lire_fichier($chemin);
        $slot = $slotChoisi ?? detecter_source($nom, $t->colonnes);
        requete('UPDATE import_log SET report_type = ? WHERE id = ?', ["zouhir:$slot", $id]);
        if ($t->nb === 0) {
            throw new ErreurMetier("Le fichier est vide ; aucune période n'a été remplacée.");
        }
        $moisDe = regle_du_mois($slot, $t, $moisChoisi);
        $mois = [];
        $sansMois = 0;
        foreach ($t->lignes() as $l) {
            $m = $moisDe($l);
            if ($m === null) {
                $sansMois++;
            } else {
                $mois[$m] = true;
            }
        }
        $mois = array_keys($mois);
        sort($mois);
        // Performance P1 : les lignes sans date planifiée sont ignorées ; ailleurs, c'est une erreur.
        if ($slot === 'prime_p1_p2' && !$mois) {
            throw new ErreurMetier("Aucune ligne avec une période exploitable : aucune donnée n'a été modifiée.");
        }
        if (!$mois || ($sansMois && $slot !== 'prime_p1_p2')) {
            throw new ErreurMetier('Période manquante ou invalide dans « ' . SOURCES[$slot]['label'] . ' » ; '
                . 'vérifiez la colonne « ' . (SOURCES[$slot]['colonne_mois'] ?? 'Mois') . ' ».');
        }
        $verrous = mois_verrouilles($slot, $mois);
        if ($verrous) {
            throw new ErreurMetier('Import refusé : ' . implode(' ; ', $verrous) . '. Défigez le mois '
                . '(Panneau de la page concernée) pour pouvoir le réimporter.');
        }
        $iDept = null;
        foreach ($t->colonnes as $i => $c) {
            if (in_array($c, COLONNES_DEPARTEMENT, true)) {
                $iDept = $i;
                break;
            }
        }
        $iCp = $iDept === null && $slot === 'prime_p1_p2' ? $t->positionNormalisee('Code postal') : null;

        return transaction(function () use ($t, $slot, $mois, $moisDe, $id, $iDept, $iCp, $sansMois) {
            $in = marqueurs(count($mois));
            $params = array_merge([$slot], $mois);
            $avant = [];
            foreach (lignes("SELECT period, COUNT(*) nb FROM zouhir_data WHERE source_slot = ? AND period IN ($in)
                GROUP BY period ORDER BY period", $params) as $l) {
                $avant[$l['period']] = (int) $l['nb'];
            }
            requete("DELETE FROM zouhir_data WHERE source_slot = ? AND period IN ($in)", $params);
            $ins = new InsertionParLots('zouhir_data',
                ['source_slot', 'period', 'departement', 'row_data', 'imported_at', 'last_import_id']);
            $date = maintenant();
            foreach ($t->lignes() as $l) {
                $m = $moisDe($l);
                if ($m === null) {
                    continue;
                }
                $dept = $iDept !== null ? entier($l[$iDept]) : ($iCp !== null ? dept_depuis_cp($l[$iCp]) : null);
                $data = [];
                foreach ($t->colonnes as $i => $c) {
                    if ($l[$i] !== null) {
                        $data[$c] = valeur_json($l[$i]);
                    }
                }
                $ins->ajouter([$slot, $m, $dept, objet_json($data), $date, $id]);
            }
            $ins->vider();
            requete('UPDATE import_log SET nb_rows_source = ?, nb_rows_new = ?, nb_rows_updated = ? WHERE id = ?',
                [$t->nb, $t->nb - $sansMois, array_sum($avant), $id]);
            return ['slot' => $slot, 'label' => SOURCES[$slot]['label'], 'periods_imported' => $mois,
                'periods_replaced' => array_keys($avant), 'replaced_by_period' => (object) $avant,
                'rows_replaced' => array_sum($avant), 'rows_imported' => $t->nb - $sansMois,
                'rows_ignored_undated' => $sansMois, 'rows_ignored_old_periods' => 0];
        });
    });
}
