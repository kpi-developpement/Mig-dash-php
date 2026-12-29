// Envoi des fichiers : compression gzip dans le navigateur avant l'envoi.
// Un CSV de 107 Mo passe à ~19 Mo : il franchit les limites de taille du
// proxy et du serveur, et l'envoi est 5 fois plus rapide. Le serveur
// décompresse (en-tête gzip reconnu automatiquement).
const SEUIL_COMPRESSION = 5 * 1024 * 1024
const ECHANTILLON_DETECTION = 2 * 1024 * 1024

export async function compresser(file) {
  if (typeof CompressionStream === 'undefined' || file.size < SEUIL_COMPRESSION) return file
  try {
    const stream = file.stream().pipeThrough(new CompressionStream('gzip'))
    const blob = await new Response(stream).blob()
    // Même nom de fichier : le serveur reconnaît le type par le contenu.
    return blob.size < file.size ? new File([blob], file.name, { type: 'application/gzip' }) : file
  } catch {
    return file  // navigateur sans compression : envoi direct
  }
}

/** Reconnaissance d'un fichier : pour un CSV, l'en-tête et un échantillon suffisent. */
export async function echantillon(file) {
  if (!/\.(csv|txt)$/i.test(file.name) || file.size <= ECHANTILLON_DETECTION) return compresser(file)
  const bytes = new Uint8Array(await file.slice(0, ECHANTILLON_DETECTION).arrayBuffer())
  const fin = bytes.lastIndexOf(10)  // dernière ligne complète
  return new File([bytes.slice(0, fin > 0 ? fin + 1 : bytes.length)], file.name, { type: file.type })
}

