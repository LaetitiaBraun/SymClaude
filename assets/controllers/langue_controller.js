import { Controller } from '@hotwired/stimulus';

/*
 * Sélecteur de langue de l'en-tête : mémorise un choix explicite dans le cookie `langue` (ADR 0010 § 1).
 *
 * Le cookie ne sert qu'à empêcher la redirection de la page d'accueil (selon Accept-Language) de contredire ce choix.
 * Valeur `fr`, `en` ou `ja`, Path=/, 1 an, SameSite=Lax, Secure en HTTPS, posé par le navigateur lui-même (donc
 * lisible par JavaScript). La navigation elle-même reste un simple lien : aucune requête n'est émise ici.
 */
export default class extends Controller {
    memoriser(event) {
        const code = event.params.code;
        if (!['fr', 'en', 'ja'].includes(code)) {
            return;
        }
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `langue=${code}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`;
    }
}
