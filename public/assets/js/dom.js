// Mini moteur d'affichage, sans bibliothèque.
//   h('div', { class: 'carte', onclick: fn }, 'texte', enfant)  → élément HTML
//   demarrer(racine, vue)  → affiche vue() dans racine
//   rafraichir()           → réaffiche après un changement d'état
// L'affichage compare l'ancien et le nouveau contenu et ne modifie que les
// différences : le curseur, le défilement et la saisie en cours sont conservés.

const PROPRIETES = ['value', 'checked', 'disabled', 'selected']

/** Un seul écouteur par type d'événement : il appelle toujours la dernière fonction affichée. */
function distribuer(e) {
  const fn = e.currentTarget.actions?.[e.type]
  if (fn) fn(e)
}

export function h(balise, attributs, ...enfants) {
  const el = document.createElement(balise)
  el.attributs = {}
  el.actions = {}
  for (const [nom, valeur] of Object.entries(attributs || {})) {
    if (nom.startsWith('on')) {
      if (valeur) { el.actions[nom.slice(2)] = valeur; el.addEventListener(nom.slice(2), distribuer) }
    } else if (nom === 'html') el.innerHTML = valeur
    else if (nom === 'ref') el.ref = valeur
    else if (valeur !== null && valeur !== undefined && valeur !== false) el.attributs[nom] = valeur
  }
  ajouter(el, enfants)
  for (const [nom, valeur] of Object.entries(el.attributs)) poser(el, nom, valeur)
  return el
}

function ajouter(el, enfants) {
  for (const enfant of enfants) {
    if (enfant === null || enfant === undefined || enfant === false || enfant === true) continue
    if (Array.isArray(enfant)) ajouter(el, enfant)
    else el.append(enfant instanceof Node ? enfant : document.createTextNode(String(enfant)))
  }
}

function poser(el, nom, valeur) {
  if (PROPRIETES.includes(nom)) el[nom] = valeur
  else if (nom !== 'cle') el.setAttribute(nom, valeur === true ? '' : valeur)
}

function retirer(el, nom) {
  if (nom === 'value') el.value = ''
  else if (PROPRIETES.includes(nom)) el[nom] = false
  else el.removeAttribute(nom)
}

const compatibles = (a, b) => a.nodeType === b.nodeType && a.nodeName === b.nodeName
  && a.attributs?.cle === b.attributs?.cle

function comparer(ancien, nouveau) {
  if (ancien.nodeType === Node.TEXT_NODE) {
    if (ancien.data !== nouveau.data) ancien.data = nouveau.data
    return
  }
  if (!nouveau.attributs) { // contenu inséré tel quel (icônes)
    if (ancien.outerHTML !== nouveau.outerHTML) ancien.replaceWith(nouveau)
    return
  }
  // Les enfants d'abord : la valeur d'une liste dépend de ses options.
  comparerEnfants(ancien, nouveau)
  for (const nom of Object.keys(ancien.attributs)) {
    if (!(nom in nouveau.attributs)) retirer(ancien, nom)
  }
  for (const [nom, valeur] of Object.entries(nouveau.attributs)) {
    if (PROPRIETES.includes(nom) ? ancien[nom] !== nouveau[nom] : ancien.attributs[nom] !== valeur) poser(ancien, nom, valeur)
  }
  ancien.attributs = nouveau.attributs
  for (const type of Object.keys(nouveau.actions)) {
    if (!(type in ancien.actions)) ancien.addEventListener(type, distribuer)
  }
  ancien.actions = nouveau.actions
  if (nouveau.ref) { ancien.ref = nouveau.ref; nouveau.ref(ancien) }
}

/** `ref` : reçoit l'élément réellement affiché, à la création et à chaque réaffichage. */
function signaler(noeud) {
  if (noeud.ref) noeud.ref(noeud)
  noeud.childNodes?.forEach(signaler)
}

function comparerEnfants(ancien, nouveau) {
  const neufs = [...nouveau.childNodes]
  let courant = ancien.firstChild
  for (const neuf of neufs) {
    // Cherche plus loin l'élément correspondant : ceux qui précèdent ont disparu.
    let trouve = courant
    while (trouve && !compatibles(trouve, neuf)) trouve = trouve.nextSibling
    if (trouve && trouve !== courant) {
      const resteUtile = neufs.slice(neufs.indexOf(neuf) + 1).some((n) => compatibles(courant, n))
      if (resteUtile) trouve = null
    }
    if (!trouve) {
      ancien.insertBefore(neuf, courant)
      signaler(neuf)
      if (neuf.attributs?.autofocus) neuf.focus()
      else neuf.querySelector?.('[autofocus]')?.focus()
      continue
    }
    while (courant !== trouve) { const suivant = courant.nextSibling; courant.remove(); courant = suivant }
    const suivant = courant.nextSibling
    comparer(courant, neuf)
    courant = suivant
  }
  while (courant) { const suivant = courant.nextSibling; courant.remove(); courant = suivant }
}

let racine = null
let vueRacine = null
let prevu = false

export function demarrer(element, vue) {
  racine = element
  vueRacine = vue
  rafraichir()
}

export function rafraichir() {
  if (prevu) return
  prevu = true
  queueMicrotask(() => {
    prevu = false
    const nouveau = document.createElement('div')
    ajouter(nouveau, [vueRacine()])
    comparerEnfants(racine, nouveau)
  })
}

/** État d'une page : etat.changer({ ... }) enregistre et réaffiche. */
export function creerEtat(initial) {
  const etat = { ...initial }
  Object.defineProperty(etat, 'changer', { value: (modif) => { Object.assign(etat, modif); rafraichir() } })
  return etat
}

/** Champ de fichier caché : on ouvre la fenêtre de choix depuis un bouton. */
export function choisirFichier(extensions, suite) {
  const champ = document.createElement('input')
  champ.type = 'file'
  champ.accept = extensions
  champ.onchange = () => { if (champ.files[0]) suite(champ.files[0]) }
  champ.click()
}
