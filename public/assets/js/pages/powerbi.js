import { creerEtat, h } from '../dom.js'
import { aPermission, envoyer, json } from '../api.js'

/** Seuls les administrateurs modifient le lien ; les autres comptes voient le rapport. */
export function pagePowerbi() {
  const etat = creerEtat({ titre: 'Tableau de bord Power BI', lien: '', actif: true, enregistre: '', chargement: true, envoi: false, erreur: '', succes: '', version: 0 })
  const modifiable = aPermission('manage_powerbi')
  const recevoir = (d) => ({ titre: d.title || 'Tableau de bord Power BI', lien: d.embed_url || '', enregistre: d.embed_url || '', actif: d.enabled !== false })
  const recharger = () => etat.changer({ version: etat.version + 1 })

  json('/api/admin/powerbi').then((d) => etat.changer(recevoir(d)))
    .catch((e) => etat.changer({ erreur: e.message })).finally(() => etat.changer({ chargement: false }))

  const enregistrer = async () => {
    etat.changer({ envoi: true, erreur: '', succes: '' })
    try {
      const d = await json('/api/admin/powerbi', envoyer('PUT', { title: etat.titre, embed_url: etat.lien.trim(), enabled: etat.actif }))
      etat.changer({ ...recevoir(d), succes: 'Configuration Power BI enregistrée.', version: etat.version + 1 })
    } catch (e) { etat.changer({ erreur: e.message }) }
    finally { etat.changer({ envoi: false }) }
  }
  const message = (classe, texte) => texte && h('div', { class: `powerbi-message ${classe}` }, texte)
  const vide = (titre, texte) => h('div', { class: 'powerbi-empty' }, h('h3', null, titre), h('p', null, texte))

  return () => {
    if (etat.chargement) return h('div', { class: 'admin-loading', cle: 'pbi-attente' }, 'Chargement de la configuration Power BI…')
    return h('section', { class: 'powerbi-admin', cle: 'pbi' },
      h('div', { class: 'powerbi-head' },
        h('div', null, h('p', null, modifiable
          ? 'Configurez le rapport Power BI affiché directement dans l’application. La configuration est réservée aux administrateurs.'
          : 'Rapport Power BI de l’équipe, intégré à l’application.')),
        etat.enregistre && h('a', { class: 'btn-secondary', href: etat.enregistre, target: '_blank', rel: 'noreferrer' }, 'Ouvrir dans Power BI ↗')),
      modifiable && h('div', { class: 'powerbi-config-card' },
        h('div', { class: 'powerbi-form-grid' },
          h('label', { class: 'powerbi-field' }, h('span', null, 'Titre affiché'),
            h('input', { value: etat.titre, maxlength: 160, placeholder: 'Ex. Suivi production', oninput: (e) => etat.changer({ titre: e.target.value }) })),
          h('label', { class: 'powerbi-field powerbi-url-field' }, h('span', null, 'Lien Power BI à intégrer'),
            h('input', { value: etat.lien, placeholder: 'https://app.powerbi.com/reportEmbed?... ou https://app.powerbi.com/view?r=...',
              oninput: (e) => etat.changer({ lien: e.target.value }) })),
          h('label', { class: 'powerbi-toggle' }, h('input', { type: 'checkbox', checked: etat.actif, onchange: (e) => etat.changer({ actif: e.target.checked }) }),
            h('span', null, 'Afficher le rapport dans l’application'))),
        h('div', { class: 'powerbi-actions' },
          h('button', { type: 'button', class: 'btn-primary', onclick: enregistrer, disabled: etat.envoi }, etat.envoi ? 'Enregistrement…' : 'Enregistrer et afficher'),
          h('button', { type: 'button', class: 'btn-secondary', disabled: !etat.lien,
            onclick: () => etat.changer({ lien: '', succes: 'Lien retiré du formulaire. Cliquez sur « Enregistrer » pour confirmer.' }) }, 'Retirer le lien')),
        h('div', { class: 'powerbi-help' }, 'Utilisez de préférence le lien fourni par Power BI via ', h('b', null, 'Fichier / Intégrer le rapport / Site web ou portail'),
          '. Un lien Power BI classique peut refuser l’affichage intégré selon les règles Microsoft ou votre organisation.'),
        message('powerbi-error', etat.erreur), message('powerbi-success', etat.succes)),
      !modifiable && message('powerbi-error', etat.erreur),
      h('div', { class: 'powerbi-view-card' },
        h('div', { class: 'powerbi-view-header' },
          h('div', null, h('strong', null, etat.titre || 'Tableau de bord Power BI'), h('span', null, etat.actif ? 'Affichage intégré' : 'Affichage désactivé')),
          etat.enregistre && etat.actif && h('button', { type: 'button', class: 'btn-secondary', onclick: recharger }, '↻ Recharger')),
        !etat.enregistre ? vide('Aucun rapport configuré', modifiable ? 'Collez un lien Power BI ci-dessus, puis cliquez sur « Enregistrer et afficher ».' : 'Un administrateur doit d’abord enregistrer le lien du rapport.')
          : !etat.actif ? vide('Rapport désactivé', 'Activez « Afficher le rapport dans l’application » pour charger la page Power BI.')
            : h('iframe', { cle: `${etat.version}-${etat.enregistre}`, class: 'powerbi-frame', title: etat.titre || 'Power BI', src: etat.enregistre,
              allow: 'fullscreen', allowfullscreen: true, referrerpolicy: 'strict-origin-when-cross-origin' })))
  }
}
