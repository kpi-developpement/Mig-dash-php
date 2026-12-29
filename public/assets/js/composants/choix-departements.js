// Liste à sélection multiple avec recherche : numéro, nom, zone, chargé
// d'affaires ou conducteur. Entrée ou clic pour cocher, Retour arrière pour
// retirer le dernier choix.
import { creerEtat, h } from '../dom.js'
import { DEPARTEMENTS, deptCode, deptLabel, deptTooltip } from '../departements.js'
import { basculer, pluriel, trierNombres } from '../formats.js'

const simplifier = (s) => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** `options` : codes proposés (tous si absent). Renvoie vue({ valeur, changer, invalide }). */
export function choixDepartements(id, options) {
  const etat = creerEtat({ recherche: '', ouvert: false, actif: 0 })
  const tous = options ? DEPARTEMENTS.filter((d) => options.includes(d.code)) : DEPARTEMENTS
  let element = null

  return ({ valeur, changer, invalide }) => {
    const q = simplifier(etat.recherche.trim())
    const trouves = !q ? tous : tous.filter((d) => deptCode(d.code).startsWith(q)
      || [d.nom, d.zone, d.chargeAffaire, d.conducteur].some((c) => simplifier(c).includes(q)))
    const codes = trouves.map((d) => d.code)
    const toutCoche = codes.length > 0 && codes.every((c) => valeur.includes(c))
    const cocher = (code) => changer(trierNombres(basculer(valeur, code)))
    const deplacer = (pas) => {
      etat.changer({ ouvert: true, actif: Math.max(0, Math.min(etat.actif + pas, trouves.length - 1)) })
      setTimeout(() => element?.querySelector('.is-active')?.scrollIntoView({ block: 'nearest' }))
    }
    const touche = (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); deplacer(1) }
      else if (e.key === 'ArrowUp') { e.preventDefault(); deplacer(-1) }
      else if (e.key === 'Enter') {
        e.preventDefault()
        if (etat.ouvert && trouves[etat.actif]) cocher(trouves[etat.actif].code)
        else etat.changer({ ouvert: true })
      } else if (e.key === 'Escape' && etat.ouvert) { e.stopPropagation(); etat.changer({ ouvert: false }) }
      else if (e.key === 'Backspace' && !etat.recherche && valeur.length) changer(valeur.slice(0, -1))
    }

    return h('div', { class: `dms ${invalide ? 'dms-invalid' : ''}`, ref: (el) => { element = el },
      onfocusout: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) etat.changer({ ouvert: false }) } },
    h('div', { class: 'dms-control', onclick: () => element.querySelector('input').focus() },
      valeur.map((code) => h('span', { class: 'dms-tag', title: deptTooltip(code), cle: code }, deptCode(code),
        h('button', { type: 'button', 'aria-label': `Retirer ${deptLabel(code)}`, onclick: (e) => { e.stopPropagation(); cocher(code) } }, '×'))),
      h('input', { id, type: 'text', role: 'combobox', 'aria-expanded': etat.ouvert ? 'true' : 'false', 'aria-controls': `${id}-liste`,
        'aria-autocomplete': 'list', autocomplete: 'off', value: etat.recherche,
        placeholder: valeur.length ? '' : 'Numéro, nom, zone, chargé d’affaires ou conducteur…',
        oninput: (e) => etat.changer({ recherche: e.target.value, ouvert: true, actif: 0 }),
        onfocus: () => etat.changer({ ouvert: true }), onkeydown: touche })),
    // mousedown neutralisé : le champ garde le curseur pendant les clics dans la liste.
    etat.ouvert && h('div', { class: 'dms-menu', onmousedown: (e) => e.preventDefault() },
      h('div', { class: 'dms-menu-head' }, h('span', null, pluriel(valeur.length, 'sélectionné')),
        h('span', { class: 'dms-menu-actions' },
          codes.length > 0 && h('button', { type: 'button',
            onclick: () => changer(toutCoche ? valeur.filter((v) => !codes.includes(v)) : trierNombres([...valeur, ...codes])) },
          toutCoche ? 'Tout désélectionner' : q ? 'Sélectionner les résultats' : 'Tout sélectionner'),
          valeur.length > 0 && h('button', { type: 'button', onclick: () => changer([]) }, 'Effacer'))),
      h('ul', { id: `${id}-liste`, role: 'listbox', 'aria-multiselectable': 'true' },
        !trouves.length && h('li', { class: 'dms-empty' }, `Aucun département ne correspond à « ${etat.recherche} »`),
        trouves.map((d, i) => h('li', { cle: d.code, role: 'option', 'aria-selected': valeur.includes(d.code) ? 'true' : 'false',
          class: `${valeur.includes(d.code) ? 'is-selected' : ''} ${i === etat.actif ? 'is-active' : ''}`, onclick: () => cocher(d.code) },
        h('span', { class: 'dms-check', 'aria-hidden': 'true' }, valeur.includes(d.code) ? '✓' : ''), h('span', { class: 'dms-code' }, deptCode(d.code)),
        h('span', { class: 'dms-text' }, h('span', { class: 'dms-name' }, d.nom),
          h('span', { class: 'dms-meta' }, `${d.zone} · ${d.chargeAffaire} · ${d.conducteur}`)))))))
  }
}
