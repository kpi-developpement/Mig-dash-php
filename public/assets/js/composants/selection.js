// Choix des départements (et des samedis pour la Prime Conducteur).
// Rien n'est recalculé avant le clic sur « Valider ».
import { creerEtat, h } from '../dom.js'
import { DEPARTEMENTS, deptCode, deptTooltip } from '../departements.js'
import { basculer, memeListe, trierNombres } from '../formats.js'

const samediCourt = (iso) => `sam. ${iso.slice(8, 10)}/${iso.slice(5, 7)}`

const puce = (texte, actif, desactive, onclick, titre, classe = '') => h('button', { type: 'button', disabled: desactive, title: titre,
  class: `cond-chip ${classe} ${actif ? 'active' : ''}`, 'aria-pressed': actif ? 'true' : 'false', onclick }, texte)

/**
 * `parCharge` : raccourcis par chargé d'affaires (Responsable de zone).
 * `samedis` : ajoute le choix des samedis travaillés (Prime Conducteur).
 */
export function selection({ parCharge = false, samedis = false } = {}) {
  const copie = (s) => ({ depts: [...s.depts], samedisRacc: [...(s.samedisRacc || [])], samedisSav: [...(s.samedisSav || [])] })
  const etat = creerEtat({ brouillon: null })
  let applique = null

  function choixSamedis(cle, titre, source, meta, sections, desactive) {
    const dispo = meta.samedis_disponibles || []
    const choisis = etat.brouillon[cle]
    const code = cle === 'samedisRacc' ? 'racc' : 'sav'
    const section = sections?.samedi_travaille?.[code]
    const erreur = meta.samedis_errors?.[code]
    const volumes = new Map((section?.par_samedi || []).map((x) => [x.date, x.nombre]))
    const poser = (liste) => etat.changer({ brouillon: { ...etat.brouillon, [cle]: liste } })
    const lien = (texte, liste) => h('button', { type: 'button', class: 'btn-link prime-inline-link', disabled: desactive, onclick: () => poser(liste) }, texte)
    return h('div', { class: 'prime-samedi-group' },
      h('div', { class: 'prime-samedi-title' }, h('span', null, titre), h('span', { class: 'cond-dept-opt' }, `source : ${source}`),
        choisis.length > 0 && lien('Aucun samedi', []),
        dispo.length > choisis.length && lien('Tous les samedis', [...dispo])),
      erreur ? h('p', { class: 'prime-samedi-warning' }, erreur)
        : section === null && h('p', { class: 'prime-samedi-warning' }, 'Source absente pour ce mois : l’indicateur restera vide.'),
      h('div', { class: 'cond-chips' }, dispo.map((jour) => puce(
        [samediCourt(jour), volumes.has(jour) && h('span', { class: 'prime-samedi-vol' }, `${volumes.get(jour)} RDV`)],
        choisis.includes(jour), desactive, () => poser(basculer(choisis, jour).sort()), null, 'prime-samedi-chip'))))
  }

  return ({ meta, sections, appliquee, appliquer, desactive }) => {
    if (appliquee !== applique) { applique = appliquee; etat.brouillon = copie(appliquee) }
    const b = etat.brouillon
    const reference = copie(appliquee)
    const modifie = Object.keys(b).some((k) => !memeListe(b[k], reference[k]))
    const dispo = meta.departements_disponibles || []
    const limite = Array.isArray(meta.perimetre)
    const poser = (depts) => etat.changer({ brouillon: { ...etat.brouillon, depts: trierNombres(depts) } })

    return h('div', { class: 'cond-dept-filter prime-selection', cle: 'selection' },
      h('div', { class: 'cond-dept-header' }, 'Départements / secteurs',
        h('span', { class: 'cond-dept-opt' }, limite ? '(limités à votre périmètre)' : '(sélection multiple)')),
      parCharge && dispo.length > 0 && h('div', { class: 'cond-chips chef-zone-shortcuts' },
        [...new Set(DEPARTEMENTS.map((d) => d.chargeAffaire))].map((charge) => {
          const codes = DEPARTEMENTS.filter((d) => d.chargeAffaire === charge && dispo.includes(d.code)).map((d) => d.code)
          return codes.length > 0 && puce(charge, memeListe(codes, b.depts), desactive, () => poser(codes), codes.map(deptCode).join(' / '))
        })),
      dispo.length ? h('div', { class: 'cond-chips' },
        puce(limite ? 'Tout mon périmètre' : 'Tous', b.depts.length === 0, desactive, () => poser([]), null, 'cond-chip-all'),
        dispo.map((d) => puce(deptCode(d), b.depts.includes(d), desactive, () => poser(basculer(b.depts, d)), deptTooltip(d))))
        : h('p', { class: 'prime-samedi-warning' }, 'Aucun département disponible dans les sources de ce mois.'),
      samedis && h('div', { class: 'prime-samedi-block' },
        h('div', { class: 'cond-dept-header' }, 'Samedis travaillés ',
          h('span', { class: 'cond-dept-opt' }, `(${(meta.samedis_disponibles || []).length} samedis en ${meta.period || '—'})`)),
        choixSamedis('samedisRacc', 'Performance global Racc (hors brassage)', 'Taux RACC Graphe', meta, sections, desactive),
        choixSamedis('samedisSav', 'Performance global SAV', 'Comparaison Mainteneurs FTTH', meta, sections, desactive)),
      h('div', { class: 'prime-selection-actions' },
        h('button', { type: 'button', class: 'btn-primary', disabled: desactive || !modifie, onclick: () => appliquer(copie(etat.brouillon)) }, 'Valider la sélection'),
        h('button', { type: 'button', class: 'btn-secondary', disabled: desactive || !modifie,
          onclick: () => etat.changer({ brouillon: copie(appliquee) }) }, 'Annuler les changements'),
        h('span', { class: 'prime-actions-hint', 'aria-live': 'polite' }, modifie ? 'Sélection modifiée : cliquez sur « Valider » pour recalculer.'
          : `Calcul affiché : ${appliquee.depts.length ? appliquee.depts.map(deptCode).join(', ') : limite ? 'tout votre périmètre' : 'tous les départements'}.`)))
  }
}
