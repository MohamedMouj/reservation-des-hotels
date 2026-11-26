const GENERIC_ERROR = 'Une erreur est survenue. Veuillez réessayer.';
const NETWORK_ERROR = 'Connexion au serveur impossible. Vérifiez votre connexion et réessayez.';
const TIMEOUT_ERROR = 'Le serveur met trop de temps à répondre. Réessayez dans quelques instants.';
const UNSAFE_MESSAGE = /(?:\bSQL\b|PDOException|Exception|Stack trace|Traceback|Fatal error|Bearer\s+\S+|access_token|authorization:|[A-Z]:\\|\/(?:var|home|srv|usr|app|workspace)\/)/i;

function messageSecurise(value) {
  if (typeof value !== 'string') return null;

  const message = value.trim();
  if (
    !message
    || message.length > 300
    || Array.from(message).some((character) => {
      const code = character.charCodeAt(0);
      return code < 32 || code === 127;
    })
    || UNSAFE_MESSAGE.test(message)
  ) {
    return null;
  }

  return message;
}

function premierMessageValidation(errors) {
  if (!errors || typeof errors !== 'object') return null;

  for (const messages of Object.values(errors)) {
    const candidates = Array.isArray(messages) ? messages : [messages];
    for (const candidate of candidates) {
      const message = messageSecurise(candidate);
      if (message) return message;
    }
  }

  return null;
}

export default function messageErreur(error, fallback = GENERIC_ERROR) {
  const status = error?.response?.status;
  const isTimeout = ['ECONNABORTED', 'ETIMEDOUT'].includes(error?.code)
    || /timeout/i.test(error?.message || '');

  if (status >= 500) return GENERIC_ERROR;

  if (status === 408 || isTimeout) {
    return TIMEOUT_ERROR;
  }

  if (!error?.response) {
    return NETWORK_ERROR;
  }

  const responseMessage = messageSecurise(error.response.data?.message);

  switch (status) {
    case 401:
      return responseMessage || 'Authentification requise.';
    case 403:
      return responseMessage || 'Accès refusé pour cette action.';
    case 404:
      return responseMessage || 'La ressource demandée est introuvable.';
    case 409:
      return responseMessage || 'Cette opération est en conflit avec l’état actuel.';
    case 422:
      return premierMessageValidation(error.response.data?.errors) || fallback;
    default:
      return fallback;
  }
}
