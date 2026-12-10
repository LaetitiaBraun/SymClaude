<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use Twig\Lexer;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * Règle d'internationalisation (ADR 0010 § 3) : aucun texte visible du site public n'est écrit en dur dans un
 * gabarit ou un contrôleur ; tout passe par une clé de traduction (`|trans`, `trans()`, `TranslatableMessage`).
 *
 * Exclus : back-office (`admin/`, `bundles/EasyAdminBundle/`, `src/Controller/Admin/`), qui reste en français en dur
 * (ADR 0010 § 5), et pages légales (`legal/`), un gabarit par langue (prose juridique : voir PagesLegalesParLangueTest).
 *
 * Restent aussi en français en dur, hors catalogue `validators`, les messages de validation propres au back-office
 * (ADR 0010 § 5) : `src/Dto/Admin/`, `src/Service/Admin/` (création d'administrateur en console) et la contrainte
 * `UniqueEntity` de `src/Entity/Category.php`, les catégories n'étant saisies qu'en back-office. Ce test ne les
 * contrôle pas ; `debug:translation` les signale comme manquants, ce qui est attendu.
 */
final class AucunTexteEnDurTest extends TestCase
{
    /** Textes autorisés tels quels : nom de marque et libellé du sélecteur de langue (chaque langue s'écrit dans sa langue). */
    private const TEXTES_AUTORISES = ['Maison Clavier'];

    /** Valeurs d'attribut autorisées telles quelles (`aria-label` du sélecteur de langue, trilingue par nature). */
    private const ATTRIBUTS_AUTORISES = ['Langue / Language / 言語'];

    /** Remplace une expression ou une balise Twig dans le texte reconstitué. */
    private const MARQUEUR = "\x01";

    private const DOSSIERS_EXCLUS = ['admin', 'bundles/EasyAdminBundle', 'legal'];

    /** Balise HTML complète (les `>` dans une valeur entre guillemets ne la terminent pas), ou commentaire HTML. */
    private const BALISE = '<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';

    /**
     * @return list<string> chemins relatifs à `templates/`
     */
    private static function gabarits(): array
    {
        $racine = \dirname(__DIR__, 2).'/templates';
        $finder = (new Finder())->files()->in($racine)->name('*.twig');
        foreach (self::DOSSIERS_EXCLUS as $dossier) {
            $finder->notPath($dossier);
        }

        $chemins = [];
        foreach ($finder as $fichier) {
            $chemins[] = $fichier->getRelativePathname();
        }
        sort($chemins);

        return $chemins;
    }

    #[Test]
    public function leParcoursCouvreLesGabaritsPublicsEtLesEmails(): void
    {
        $gabarits = self::gabarits();

        self::assertGreaterThan(25, \count($gabarits), 'Le parcours des gabarits publics est vide ou tronqué.');
        self::assertContains('base.html.twig', $gabarits);
        self::assertContains('emails/commande_confirmation.txt.twig', $gabarits);
        self::assertContains('bundles/TwigBundle/Exception/error404.html.twig', $gabarits);
        self::assertNotContains('legal/mentions_legales.html.twig', $gabarits, 'Les pages légales sont exclues (un gabarit par langue).');
    }

    #[Test]
    public function aucunGabaritPublicNeContientDeTexteEnDur(): void
    {
        $lexer = new Lexer(new Environment(new ArrayLoader()));
        $violations = [];

        foreach (self::gabarits() as $chemin) {
            $code = (string) file_get_contents(\dirname(__DIR__, 2).'/templates/'.$chemin);
            $flux = $lexer->tokenize(new Source($code, $chemin));

            // Le texte « statique » du gabarit est reconstitué d'un seul tenant : chaque suite de jetons Twig
            // (`{{ … }}`, `{% … %}`) y est remplacée par un marqueur, ce qui garde les balises et leurs attributs entiers.
            $statique = '';
            $enTexte = true;
            while (!$flux->isEOF()) {
                $jeton = $flux->next();
                if ($jeton->test(Token::TEXT_TYPE)) {
                    $statique .= $jeton->getValue();
                    $enTexte = true;
                } elseif ($enTexte && !$jeton->test(Token::EOF_TYPE)) {
                    $statique .= self::MARQUEUR;
                    $enTexte = false;
                }
            }

            foreach (self::problemes($statique) as $probleme) {
                $ligne = 1 + substr_count(substr($code, 0, (int) strpos($code, mb_substr($probleme['extrait'], 0, 12) ?: "\0")), "\n");
                $violations[] = \sprintf('%s:%d : %s', $chemin, $ligne, $probleme['message']);
            }
        }

        self::assertSame([], $violations, "Textes en dur dans les gabarits publics (utiliser une clé de traduction) :\n".implode("\n", $violations));
    }

    /**
     * @return iterable<string, array{string, bool}> texte statique reconstitué, faute attendue
     */
    public static function echantillons(): iterable
    {
        $m = self::MARQUEUR;

        yield 'texte nu' => ['<p>Bonjour</p>', true];
        yield 'texte après une expression' => ['<p>'.$m.' articles</p>', true];
        yield 'attribut title littéral' => ['<button title="Activer">'.$m.'</button>', true];
        yield 'attribut aria-label partiel' => ['<a aria-label="Retirer '.$m.' du panier">'.$m.'</a>', true];
        yield 'attribut alt littéral' => ['<img src="'.$m.'" alt="Piano">', true];
        yield 'placeholder littéral' => ['<input placeholder="Email">', true];
        yield 'expression seule' => ['<p>'.$m.'</p>', false];
        yield 'attribut entièrement traduit' => ['<a title="'.$m.'" aria-label="'.$m.'">'.$m.'</a>', false];
        yield 'flèche et symboles' => ['<p>&larr; '.$m.' &times; '.$m.' (1) + 2 — </p>', false];
        yield '> dans un attribut' => ['<button data-action="a->b#c">'.$m.'</button>', false];
        yield 'nom de marque' => ['<a class="x">Maison Clavier</a>', false];
        yield 'sélecteur de langue' => ['<div aria-label="Langue / Language / 言語">'.$m.'</div>', false];
        yield 'commentaire HTML' => ['<!-- Texte --><p>'.$m.'</p>', false];
    }

    #[Test]
    #[DataProvider('echantillons')]
    public function ledetecteurDeTexteEnDurReconnaitLesCasTypiques(string $texte, bool $faute): void
    {
        self::assertSame($faute, [] !== self::problemes($texte));
    }

    #[Test]
    public function aucunControleurPublicNeFabriqueUnFlashEnDur(): void
    {
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php')->notPath('Controller/Admin');
        $violations = [];

        foreach ($finder as $fichier) {
            // Un flash dont le second argument est une chaîne littérale est un texte en dur.
            if (1 === preg_match('/addFlash\(\s*\'[a-z]+\'\s*,\s*[\'"]/', $fichier->getContents())) {
                $violations[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $violations, 'addFlash() avec un texte littéral (passer par TranslatorInterface) : '.implode(', ', $violations));
    }

    /**
     * Problèmes du texte statique d'un gabarit (hors expressions Twig, remplacées par un marqueur).
     *
     * @return list<array{message: string, extrait: string}>
     */
    public static function problemes(string $texte): array
    {
        $problemes = [];

        // Attributs lisibles par les personnes : le littéral est interdit, même partiel (valeur mêlée à `{{ … }}`).
        preg_match_all('/(?<=\s)(title|alt|aria-label|placeholder)\s*=\s*(["\'])((?:(?!\2).)*)\2/su', $texte, $attributs, \PREG_SET_ORDER);
        foreach ($attributs as $attribut) {
            if (1 === preg_match('/\p{L}/u', $attribut[3]) && !\in_array($attribut[3], self::ATTRIBUTS_AUTORISES, true)) {
                $problemes[] = ['message' => \sprintf('attribut %s littéral « %s »', $attribut[1], trim($attribut[3])), 'extrait' => $attribut[3]];
            }
        }

        // Texte visible : ce qui reste une fois les balises et les entités retirées.
        $visible = (string) preg_replace('/'.self::BALISE.'/su', ' ', $texte);
        $visible = (string) preg_replace('/&#?[a-zA-Z0-9]+;/', ' ', $visible);
        $visible = str_replace([...self::TEXTES_AUTORISES, self::MARQUEUR], ' ', $visible);
        if (1 === preg_match('/\p{L}/u', $visible)) {
            $extrait = trim((string) preg_replace('/\s+/u', ' ', $visible));
            $problemes[] = ['message' => \sprintf('texte en dur « %s »', $extrait), 'extrait' => $extrait];
        }

        return $problemes;
    }
}
