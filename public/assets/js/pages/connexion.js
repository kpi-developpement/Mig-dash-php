import { creerEtat, h } from '../dom.js'
import { adresse, chargerProfil, connexion, envoyer, json, session } from '../api.js'
import { icone } from '../icones.js'
import { champ, modale } from '../composants/modale.js'

export function pageConnexion() {
  const etat = creerEtat({ identifiant: '', motDePasse: '', visible: false, occupe: false, erreur: null })

  const envoyerFormulaire = async (e) => {
    e.preventDefault()
    etat.changer({ occupe: true, erreur: null })
    try { await connexion(etat.identifiant, etat.motDePasse); etat.changer({ motDePasse: '' }) }
    catch (err) { etat.changer({ erreur: err.message }) }
    finally { etat.changer({ occupe: false }) }
  }

  return () => h('div', { class: 'login-page' },
    h('section', { class: 'login-aside', 'aria-hidden': 'true' },
      h('div', { class: 'login-arcs' }, h('span'), h('span'), h('span'), h('span')),
      h('div', { class: 'login-aside-text' },
        h('h2', null, 'Pilotage des CR et des primes'),
        h('p', null, 'Suivi des interventions, indicateurs RACC et SAV, primes par secteur.'))),
    h('section', { class: 'login-main' },
      h('form', { class: 'login-card', onsubmit: envoyerFormulaire, novalidate: true },
        h('img', { src: adresse('assets/img/kyntus-logo.png'), alt: 'Kyntus Morocco', class: 'login-logo' }),
        h('h1', { class: 'login-title' }, 'Connexion'),
        h('p', { class: 'login-sub' }, 'Accédez à votre espace de suivi'),
        champ('Identifiant', { type: 'text', value: etat.identifiant, autofocus: true, autocomplete: 'username',
          placeholder: 'Votre identifiant', oninput: (e) => etat.changer({ identifiant: e.target.value }) }),
        h('label', { class: 'login-label' }, 'Mot de passe',
          h('span', { class: 'login-pw' },
            h('input', { type: etat.visible ? 'text' : 'password', value: etat.motDePasse, autocomplete: 'current-password',
              placeholder: '••••••••', oninput: (e) => etat.changer({ motDePasse: e.target.value }) }),
            h('button', { type: 'button', class: 'login-pw-toggle', onclick: () => etat.changer({ visible: !etat.visible }),
              'aria-label': etat.visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe' },
            icone(etat.visible ? 'eyeOff' : 'eye', 18)))),
        etat.erreur && h('div', { class: 'login-error', role: 'alert' }, etat.erreur),
        h('button', { type: 'submit', class: 'btn-primary login-btn', disabled: etat.occupe || !etat.identifiant || !etat.motDePasse },
          etat.occupe ? [h('span', { class: 'login-spinner', 'aria-hidden': 'true' }), ' Connexion…'] : 'Se connecter'),
        h('p', { class: 'login-hint' }, 'Mot de passe oublié ? Contactez votre administrateur : il peut le réinitialiser depuis « Comptes et accès ». Vous pourrez ensuite le changer après connexion.')),
      h('footer', { class: 'login-footer' }, '© Kyntus Morocco')))
}

/** Changement de mot de passe : obligatoire à la première connexion. */
export function fenetreMotDePasse(fermer) {
  const etat = creerEtat({ actuel: '', nouveau: '', confirmation: '', occupe: false, erreur: null })
  const saisie = (libelle, nom, autofocus) => champ(libelle, { type: 'password', value: etat[nom], required: true, autofocus,
    autocomplete: nom === 'actuel' ? 'current-password' : 'new-password', oninput: (e) => etat.changer({ [nom]: e.target.value }) })

  const valider = async () => {
    if (etat.nouveau !== etat.confirmation) { etat.changer({ erreur: 'Les nouveaux mots de passe ne correspondent pas' }); return }
    if (etat.nouveau.length < 6) { etat.changer({ erreur: 'Minimum 6 caractères' }); return }
    etat.changer({ occupe: true, erreur: null })
    try {
      await json('/api/auth/change-password', envoyer('POST', { current_password: etat.actuel, new_password: etat.nouveau }))
      await chargerProfil()
      fermer()
    } catch (err) { etat.changer({ erreur: err.message, occupe: false }) }
  }

  return () => modale({ titre: 'Changer le mot de passe', action: 'Enregistrer', erreur: etat.erreur, occupe: etat.occupe,
    fermer, valider, fermable: !session.utilisateur?.must_change_password },
  session.utilisateur?.must_change_password && h('p', { class: 'field-hint field-hint-block' },
    'Première connexion : choisissez votre propre mot de passe pour continuer.'),
  saisie('Mot de passe actuel', 'actuel', true), saisie('Nouveau mot de passe', 'nouveau'), saisie('Confirmer', 'confirmation'))
}
