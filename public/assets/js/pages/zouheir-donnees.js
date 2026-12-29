// Consultation d'une source : recherche, filtre par département, tri, pagination.
import { creerEtat, h } from '../dom.js'
import { json } from '../api.js'
import { entierFr } from '../formats.js'

export function tableauDonnees(source, mois, fermer) {
  const etat = creerEtat({ donnees: null, chargement: true, erreur: null, recherche: '', departement: '',
    filtres: { page: 1, page_size: 50, departement: '', period: mois, search: '', sort_col: '', sort_dir: 'asc' } })
  let demande = 0

  const charger = async (modif = {}) => {
    // Changer un filtre ou le tri ramène à la page 1.
    const filtres = { ...etat.filtres, page: 1, ...modif }
    const numero = ++demande
    etat.changer({ filtres, chargement: true, erreur: null })
    const q = new URLSearchParams(Object.entries(filtres).filter(([, v]) => v !== ''))
    try {
      const donnees = await json(`/api/zouhir/${source.slot}?${q}`)
      if (numero === demande) etat.changer({ donnees })
    } catch (e) { if (numero === demande) etat.changer({ erreur: e.message }) }
    finally { if (numero === demande) etat.changer({ chargement: false }) }
  }
  charger()

  const trier = (colonne) => charger(etat.filtres.sort_col === colonne
    ? { sort_dir: etat.filtres.sort_dir === 'asc' ? 'desc' : 'asc' } : { sort_col: colonne, sort_dir: 'asc' })
  const filtre = (cle, bouton, attributs, appliquer) => h('form', { class: 'zh-filter-group', onsubmit: (e) => { e.preventDefault(); appliquer(etat[cle].trim()) } },
    h('input', { ...attributs, 'aria-label': attributs.placeholder, value: etat[cle], oninput: (e) => etat.changer({ [cle]: e.target.value }) }),
    h('button', { type: 'submit', class: 'btn-secondary' }, bouton))

  return () => {
    const { donnees: d, filtres: f } = etat
    const filtree = !!(f.search || f.departement || f.period)
    return h('div', { class: 'zh-table-panel' },
      h('div', { class: 'zh-table-header' },
        h('div', null, h('h3', { class: 'zh-table-title' }, d?.label || source.label),
          d && h('p', { class: 'zh-table-sub' }, `${entierFr(d.total)} ligne${d.total > 1 ? 's' : ''}`
            + `${filtree && d.total_avant_recherche !== d.total ? ` (sur ${entierFr(d.total_avant_recherche)} au total)` : ''} · ${d.columns.length} colonnes`)),
        h('button', { type: 'button', class: 'btn-secondary', onclick: fermer }, '← Retour aux sources')),
      h('div', { class: 'zh-table-filters' },
        filtre('recherche', 'Rechercher', { type: 'text', placeholder: 'Rechercher dans toutes les colonnes…' }, (search) => charger({ search })),
        filtre('departement', 'Filtrer', { type: 'number', min: 1, placeholder: 'N° département', style: 'width:140px' }, (departement) => charger({ departement })),
        source.periods?.length > 0 && h('select', { class: 'zh-period-select', 'aria-label': 'Mois', value: f.period, onchange: (e) => charger({ period: e.target.value }) },
          h('option', { value: '' }, 'Toutes les périodes'), source.periods.map((p) => h('option', { value: p }, p))),
        filtree && h('button', { type: 'button', class: 'btn-link',
          onclick: () => { etat.changer({ recherche: '', departement: '' }); charger({ search: '', departement: '', period: '' }) } }, 'Réinitialiser les filtres')),
      etat.erreur && h('div', { class: 'upload-error', role: 'alert' }, etat.erreur),
      etat.chargement && h('div', { class: 'zh-table-loading' }, 'Chargement…'),
      !etat.chargement && d && (d.rows.length === 0
        ? h('div', { class: 'empty-panel' }, h('div', { class: 'empty-panel-inner' }, h('h3', null, 'Aucun résultat'), h('p', null, 'Aucune ligne ne correspond à ces filtres.')))
        : [
          h('div', { class: 'zh-table-scroll' }, h('table', { class: 'zh-table' },
            h('thead', null, h('tr', null, d.columns.map((c) => h('th', { class: 'zh-th-sortable', onclick: () => trier(c) }, c,
              f.sort_col === c && h('span', { class: 'zh-sort-arrow' }, f.sort_dir === 'asc' ? ' ▲' : ' ▼'))))),
            h('tbody', null, d.rows.map((ligne) => h('tr', null, d.columns.map((c) => h('td', null, ligne[c] == null ? '' : String(ligne[c])))))))),
          h('div', { class: 'zh-pagination' },
            h('button', { type: 'button', class: 'btn-secondary', disabled: d.page <= 1, onclick: () => charger({ page: d.page - 1 }) }, '← Précédent'),
            h('span', { class: 'zh-page-info' }, `Page ${d.page} / ${d.nb_pages}`),
            h('button', { type: 'button', class: 'btn-secondary', disabled: d.page >= d.nb_pages, onclick: () => charger({ page: d.page + 1 }) }, 'Suivant →'),
            h('select', { class: 'zh-page-size', 'aria-label': 'Lignes par page', value: String(d.page_size), onchange: (e) => charger({ page_size: Number(e.target.value) }) },
              [25, 50, 100, 250].map((n) => h('option', { value: n }, `${n} / page`)))),
        ]))
  }
}
