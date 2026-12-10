import { Controller } from '@hotwired/stimulus';

/*
 * Sélecteur de langue de l'en-tête : mémorise un choix explicite dans le cookie `langue` (ADR 0010 § 1).
 *
 * Le cookie décide de la langue de la page d'accueil : `en` ou `ja` redirige vers `/en/` ou `/ja/`, `fr` reste sur `/`,
 * et il l'emporte sur Accept-Language (qui ne sert que sans cookie valide).
 * Valeur `fr`, `en` ou `ja`, Path=/, 1 an, SameSite=Lax, Secure en HTTPS, posé par le navigateur lui-même (donc
 * lisible par JavaScript). La navigation elle-même reste un simple lien : aucune requête n'est émise ici.
 * Les liens portent `data-turbo="false"` et `data-turbo-prefetch="false"` (Turbo ne teste que le lien lui-même pour le préchargement) : le clic natif écrit le cookie de façon synchrone avant le chargement complet de la page.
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
