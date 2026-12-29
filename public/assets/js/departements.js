// Référentiel des départements gérés par Kyntus : seuls ceux-ci sont proposés
// dans les listes de sélection. À tenir aligné avec
// src/departements.php (contrôle côté serveur).
export const DEPARTEMENTS = [
  [3, 'Allier', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
  [7, 'Ardèche', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
  [13, 'Bouches-du-Rhône', 'Kamel BOUCHAKOR', 'SUD-EST', 'Abdelmonem'],
  [24, 'Dordogne', 'Kamel BOUCHAKOR', 'SUD-OUEST', 'Salah Eddine'],
  [26, 'Drôme', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
  [27, 'Eure', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Mostapha'],
  [28, 'Eure-et-Loir', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Mostapha'],
  [36, 'Indre', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
  [37, 'Indre-et-Loire', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
  [40, 'Landes', 'Quentin TRICHEUX', 'SUD-OUEST', 'Stéphane'],
  [41, 'Loir-et-Cher', 'Romain CARNEIRO', 'CVL', 'Ahmed - Sofiane'],
  [44, 'Loire-Atlantique', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
  [48, 'Lozère', 'Kamel BOUCHAKOR', 'SUD-EST', 'Thomas'],
  [49, 'Maine-et-Loire', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
  [50, 'Manche', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Raphael'],
  [59, 'Nord', 'Hicham HYANI', 'NDF', 'Hervé'],
  [64, 'Pyrénées-Atlantiques', 'Quentin TRICHEUX', 'SUD-OUEST', 'Stéphane'],
  [75, 'Paris', 'Hicham HYANI', 'IDF', 'Walid'],
  [76, 'Seine-Maritime', 'Romain CARNEIRO', 'NORMANDIE - LA MANCHE', 'Shynese'],
  [77, 'Seine-et-Marne', 'Hicham HYANI', 'IDF', 'Habib'],
  [79, 'Deux-Sèvres', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
  [84, 'Vaucluse', 'Kamel BOUCHAKOR', 'SUD-EST', 'Abdelmonem'],
  [85, 'Vendée', 'Quentin TRICHEUX', 'OUEST', 'Romain - Pierrick - JB'],
  [91, 'Essonne', 'Hicham HYANI', 'IDF', 'Pacôme'],
  [93, 'Seine-Saint-Denis', 'Hicham HYANI', 'IDF', 'Aziz'],
].map(([code, nom, chargeAffaire, zone, conducteur]) => ({ code, nom, chargeAffaire, zone, conducteur }))

const BY_CODE = new Map(DEPARTEMENTS.map((d) => [d.code, d]))

export const deptCode = (code) => String(code).padStart(2, '0')
export const deptInfo = (code) => BY_CODE.get(Number(code)) || null
export const deptNom = (code) => deptInfo(code)?.nom || ''
export const deptLabel = (code) => {
  const nom = deptNom(code)
  return nom ? `${deptCode(code)} — ${nom}` : deptCode(code)
}
/** Info-bulle complète : département, zone, chargé d'affaires, conducteur. */
export const deptTooltip = (code) => {
  const d = deptInfo(code)
  if (!d) return deptCode(code)
  return `${deptCode(code)} — ${d.nom}\nZone : ${d.zone}\nChargé d'affaires : ${d.chargeAffaire}\nConducteur : ${d.conducteur}`
}
