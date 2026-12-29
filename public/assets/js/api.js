// Session de l'utilisateur et appels à l'API PHP.
import { rafraichir } from './dom.js'

const CLE_JETON = 'mig_token'
// Fonctionne à la racine d'un domaine comme dans un sous-dossier (http://serveur/mig/).
const BASE = new URL('.', document.baseURI).pathname

export const session = { jeton: null, utilisateur: null, chargement: true }
try { session.jeton = localStorage.getItem(CLE_JETON) } catch { /* stockage indisponible */ }

const memoriser = (jeton) => {
  session.jeton = jeton
  try { jeton ? localStorage.setItem(CLE_JETON, jeton) : localStorage.removeItem(CLE_JETON) } catch { /* idem */ }
}

/** '/api/users' → '/mig/api/users' si l'application est dans un sous-dossier. */
export const adresse = (chemin) => BASE + chemin.replace(/^\//, '')

export async function lireErreur(reponse) {
  try {
    const { detail } = await reponse.json()
    if (typeof detail === 'string') return detail
    if (Array.isArray(detail)) return detail.map((d) => d.msg || d).join(' · ')
  } catch { /* réponse non JSON */ }
  return `Erreur ${reponse.status}`
}

export function appel(chemin, options = {}) {
  const entetes = { ...(options.headers || {}) }
  if (session.jeton) entetes.Authorization = `Bearer ${session.jeton}`
  return fetch(adresse(chemin), { ...options, headers: entetes })
}

/** Appel qui renvoie le JSON, ou lève une erreur avec le message du serveur. */
export async function json(chemin, options) {
  const reponse = await appel(chemin, options)
  if (!reponse.ok) throw new Error(await lireErreur(reponse))
  return reponse.status === 204 ? null : reponse.json()
}

export const envoyer = (methode, corps) => ({
  method: methode, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(corps),
})

export async function telecharger(chemin, nomParDefaut) {
  const reponse = await appel(chemin)
  if (!reponse.ok) throw new Error(await lireErreur(reponse))
  const nom = (reponse.headers.get('content-disposition') || '').match(/filename="([^"]+)"/)?.[1]
  const url = URL.createObjectURL(await reponse.blob())
  const lien = document.createElement('a')
  lien.href = url
  lien.download = nom || nomParDefaut
  document.body.appendChild(lien); lien.click(); lien.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export async function chargerProfil() {
  if (session.jeton) {
    try {
      const reponse = await appel('/api/auth/me')
      if (reponse.status === 401) { memoriser(null); session.utilisateur = null }
      else if (reponse.ok) session.utilisateur = await reponse.json()
    } catch { /* serveur injoignable : on ne déconnecte pas */ }
  }
  session.chargement = false
  rafraichir()
}

export async function connexion(identifiant, motDePasse) {
  const reponse = await fetch(adresse('/api/auth/login'), {
    method: 'POST', body: new URLSearchParams({ username: identifiant, password: motDePasse }),
  })
  if (!reponse.ok) throw new Error(await lireErreur(reponse))
  memoriser((await reponse.json()).access_token)
  await chargerProfil()
}

export function deconnexion() {
  memoriser(null)
  // Repart d'une page vierge : aucune donnée du compte précédent ne reste en mémoire.
  location.reload()
}

export const aPermission = (permission) => (session.utilisateur?.permissions || []).includes(permission)
/** Aucun onglet enregistré = tous les onglets du rôle. */
export const voitOnglet = (cle) => {
  const u = session.utilisateur
  return !!u && (!u.modules?.length || u.modules.includes(cle))
}
