// Formats d'affichage partagés.
const absent = (v) => v === null || v === undefined || v === '' || Number.isNaN(Number(v))

/** 83.5 → « 83.50% » (tableaux de prime, comme dans l'Excel). */
export const pct = (v) => (absent(v) ? '' : `${Number(v).toFixed(2)}%`)
/** 83.5 → « 83,50% », tiret si absent (tableaux de suivi). */
export const pctFr = (v) => (absent(v) ? '—' : `${Number(v).toFixed(2).replace('.', ',')}%`)
export const nombre = (v, decimales = 2, langue = 'en-US') => (absent(v) ? ''
  : Number(v).toLocaleString(langue, { minimumFractionDigits: decimales, maximumFractionDigits: decimales }))
export const entierFr = (v) => (v ?? 0).toLocaleString('fr-FR')
export const nombreFr = (v) => (v === null || v === undefined ? '' : Number(v).toLocaleString('fr-FR', { maximumFractionDigits: 4 }))
export const valeur = (v, unite) => (unite === 'pct' ? pct(v) : nombre(v))

/** Date technique (UTC en base) → heure locale du navigateur. */
export const dateHeure = (iso) => (iso
  ? new Date(/[zZ]|[+-]\d{2}:\d{2}$/.test(iso) ? iso : `${iso}Z`).toLocaleString('fr-FR', {
    day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  : '—')
export const moisFr = (periode) => {
  if (!periode) return 'Sans mois'
  const [annee, mois] = periode.split('-').map(Number)
  return new Intl.DateTimeFormat('fr-FR', { month: 'short', year: 'numeric' }).format(new Date(annee, mois - 1, 1))
}
export const pluriel = (n, mot) => `${n} ${mot}${n > 1 ? 's' : ''}`
export const memeListe = (a, b) => a.length === b.length && [...a].sort().join() === [...b].sort().join()
export const trierNombres = (liste) => [...new Set(liste)].sort((a, b) => a - b)
/** Ajoute ou retire une valeur d'une liste. */
export const basculer = (liste, v) => (liste.includes(v) ? liste.filter((x) => x !== v) : [...liste, v])
