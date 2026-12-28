<?php
/**
 * Départements gérés par Kyntus : seuls ces codes peuvent être attribués à un
 * compte et proposés à la sélection. À garder aligné avec
 * public/assets/js/departements.js.
 */
declare(strict_types=1);

/** code => [département, chargé d'affaires, zone, conducteur] */
const DEPARTEMENTS = [
    3 => ['Allier', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
    7 => ['Ardèche', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
    13 => ['Bouches-du-Rhône', 'Kamel BOUCHAKOR', 'SUD-EST', 'Abdelmonem'],
    24 => ['Dordogne', 'Kamel BOUCHAKOR', 'SUD-OUEST', 'Salah Eddine'],
    26 => ['Drôme', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
    27 => ['Eure', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Mostapha'],
    28 => ['Eure-et-Loir', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Mostapha'],
    36 => ['Indre', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
    37 => ['Indre-et-Loire', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
    40 => ['Landes', 'Quentin TRICHEUX', 'SUD-OUEST', 'Stéphane'],
    41 => ['Loir-et-Cher', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
    44 => ['Loire-Atlantique', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
    48 => ['Lozère', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
    49 => ['Maine-et-Loire', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
    50 => ['Manche', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Raphael'],
    59 => ['Nord', 'Hicham HYANI', 'NDF', 'Hervé'],
    64 => ['Pyrénées-Atlantiques', 'Quentin TRICHEUX', 'SUD-OUEST', 'Stéphane'],
    75 => ['Paris', 'Hicham HYANI', 'IDF', 'Walid'],
    76 => ['Seine-Maritime', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Shynese'],
    77 => ['Seine-et-Marne', 'Hicham HYANI', 'IDF', 'Habib'],
    79 => ['Deux-Sèvres', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
    84 => ['Vaucluse', 'Kamel BOUCHAKOR', 'SUD-EST', 'Abdelmonem'],
    85 => ['Vendée', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
    91 => ['Essonne', 'Hicham HYANI', 'IDF', 'Pacôme'],
    93 => ['Seine-Saint-Denis', 'Hicham HYANI', 'IDF', 'Aziz'],
];
