import { h } from '../dom.js'

/** Fenêtre avec formulaire : fermée par « Annuler », un clic à côté ou Échap. */
export function modale({ titre, erreur, occupe, action, occupeTexte = '…', bloque = false, fermer, valider, fermable = true }, ...contenu) {
  const quitter = fermable ? fermer : null
  return h('div', { class: 'modal-backdrop', cle: `modale-${titre}`,
    onmousedown: (e) => { if (e.target === e.currentTarget) quitter?.() },
    onkeydown: (e) => { if (e.key === 'Escape') quitter?.() } },
  h('form', { class: 'modal-card', role: 'dialog', 'aria-modal': 'true', 'aria-label': titre,
    onsubmit: (e) => { e.preventDefault(); if (!occupe) valider() } },
  h('h2', null, titre),
  contenu,
  erreur && h('div', { class: 'login-error', role: 'alert' }, erreur),
  h('div', { class: 'modal-actions' },
    fermable && h('button', { type: 'button', class: 'btn-secondary', onclick: fermer }, 'Annuler'),
    h('button', { type: 'submit', class: 'btn-primary', disabled: occupe || bloque }, occupe ? occupeTexte : action))))
}

export const champ = (libelle, attributs, aide) => h('label', { class: 'login-label' }, libelle, h('input', attributs), aide)
