// Publication d'une source dans l'API publique : l'administrateur choisit les
// colonnes. Une fois publiée, la source se lit sans compte ni clé.
import { creerEtat, h } from '../dom.js'
import { envoyer, json } from '../api.js'
import { basculer } from '../formats.js'
import { copier, urlApi } from './zouheir.js'

export function accesApi({ slot, label }, fermer) {
  const etat = creerEtat({ disponibles: [], cochees: [], enregistrees: [], publiee: false, filtre: '', chargement: true, envoi: false, erreur: '', message: '' })
  const chemin = `/api/integrations/zouhir/publications/${encodeURIComponent(slot)}`
  const url = urlApi(slot)

  json(chemin).then((d) => etat.changer({ disponibles: d.available_columns || [], cochees: d.columns || [], enregistrees: d.columns || [], publiee: !!d.enabled }))
    .catch((e) => etat.changer({ erreur: e.message })).finally(() => etat.changer({ chargement: false }))

  const executer = async (action) => {
    etat.changer({ envoi: true, erreur: '', message: '' })
    try { await action() } catch (e) { etat.changer({ erreur: e.message }) } finally { etat.changer({ envoi: false }) }
  }
  const publier = () => {
    if (!window.confirm(`Publier ${etat.cochees.length} colonne(s) de « ${label} » pour toute personne disposant de l’URL ? Aucun compte ni clé ne sera nécessaire.`)) return
    executer(async () => {
      const d = await json(chemin, envoyer('PUT', { columns: etat.cochees }))
      etat.changer({ publiee: !!d.enabled, cochees: d.columns || [], enregistrees: d.columns || [],
        message: 'Publication active : l’URL JSON, le schéma et le CSV sont consultables sans clé depuis le réseau autorisé.' })
    })
  }
  const arreter = () => {
    if (!window.confirm(`Arrêter immédiatement le partage anonyme de « ${label} » ?`)) return
    executer(async () => {
      await json(chemin, { method: 'DELETE' })
      etat.changer({ publiee: false, message: 'Publication désactivée : les appels anonymes à cette URL sont désormais bloqués.' })
    })
  }
  const adresseCopiable = (texte, bouton) => h('div', { class: 'zhapi-url' }, h('code', null, texte),
    h('button', { type: 'button', class: 'btn-secondary', onclick: async () => { if (await copier(texte)) etat.changer({ message: 'URL copiée' }) } }, bouton))

  return () => {
    const trouvees = etat.disponibles.filter((c) => c.toLocaleLowerCase('fr-FR').includes(etat.filtre.toLocaleLowerCase('fr-FR')))
    return h('section', { class: 'zhapi', 'aria-label': `Partage API de ${label}`, cle: `api-${slot}` },
      h('div', { class: 'zhapi-heading' }, h('div', null, h('h4', null, `URL API publique · ${label}`),
        h('p', null, 'Une URL JSON par fichier, sans clé ni connexion après publication. Publication contrôlée par colonne.')),
      h('button', { type: 'button', class: 'btn-secondary', onclick: fermer }, 'Fermer')),
      h('p', { role: 'status', class: etat.publiee ? 'zhapi-statut zhapi-statut--publiee' : 'zhapi-statut' },
        etat.publiee ? '● Publiée — toute personne pouvant joindre le serveur peut lire les colonnes choisies' : '● Non publiée — aucun accès anonyme'),
      adresseCopiable(url, 'Copier l’URL'),
      etat.publiee && h('div', { class: 'zhapi-links' }, [['Tester JSON', ''], ['Schéma / colonnes', '/schema'], ['Télécharger CSV', '/csv']]
        .map(([texte, fin]) => h('a', { href: url + fin, target: '_blank', rel: 'noreferrer' }, texte))),
      etat.publiee && etat.enregistrees.length > 0 && adresseCopiable(
        `${url}?${new URLSearchParams({ columns: etat.enregistrees.slice(0, 2).join(','), page_size: 100 })}`, 'Copier l’exemple avec colonnes'),
      h('p', { class: 'zhapi-tip' }, 'Une URL publique rend les colonnes sélectionnées consultables par toute personne ayant accès au serveur. Pour un accès depuis Internet, demandez à l’équipe informatique une publication HTTPS contrôlée.'),
      etat.chargement && h('p', null, 'Chargement de la configuration…'),
      etat.erreur && h('p', { class: 'zhapi-error', role: 'alert' }, etat.erreur), etat.message && h('p', { class: 'zhapi-ok', role: 'status' }, etat.message),
      !etat.chargement && h('form', { class: 'zhapi-form', onsubmit: (e) => { e.preventDefault(); publier() } },
        h('h5', null, `Colonnes publiées dans l’API (${etat.cochees.length} sur ${etat.disponibles.length})`),
        h('p', { class: 'zhapi-tip' }, 'Ne sélectionnez pas de noms, identifiants individuels, numéros de téléphone ou autres données internes sans autorisation de votre entreprise. Les nouvelles colonnes importées ne deviennent jamais publiques automatiquement.'),
        !etat.disponibles.length ? h('p', null, 'Importez d’abord un fichier de cette source pour identifier ses colonnes.') : [
          h('label', { class: 'zhapi-col-label' }, 'Rechercher une colonne', h('input', { type: 'search', value: etat.filtre, placeholder: 'Rechercher…', oninput: (e) => etat.changer({ filtre: e.target.value }) })),
          h('div', { class: 'zhapi-col-actions' },
            h('button', { type: 'button', class: 'btn-link', onclick: () => etat.changer({ cochees: [...new Set([...etat.cochees, ...trouvees])] }) }, `${etat.filtre ? 'Cocher les résultats' : 'Tout cocher'} (${trouvees.length})`),
            h('button', { type: 'button', class: 'btn-link', onclick: () => etat.changer({ cochees: etat.cochees.filter((c) => !trouvees.includes(c)) }) }, etat.filtre ? 'Décocher les résultats' : 'Tout décocher')),
          h('div', { class: 'zhapi-columns' }, trouvees.map((c) => h('label', { cle: c },
            h('input', { type: 'checkbox', checked: etat.cochees.includes(c), onchange: () => etat.changer({ cochees: basculer(etat.cochees, c) }) }), h('span', null, c)))),
          h('div', { class: 'zhapi-actions' },
            h('button', { type: 'submit', class: 'btn-primary', disabled: etat.envoi || !etat.cochees.length },
              etat.envoi ? 'Enregistrement…' : etat.publiee ? 'Enregistrer les colonnes publiques' : 'Publier cette API sans clé'),
            etat.publiee && h('button', { type: 'button', class: 'btn-secondary', disabled: etat.envoi, onclick: arreter }, 'Arrêter la publication'))]))
  }
}
