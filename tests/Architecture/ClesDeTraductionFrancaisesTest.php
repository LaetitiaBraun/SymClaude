<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\Transporteur;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Toute clé de traduction utilisée par les gabarits publics et par `src/` existe dans les fichiers français
 * (`translations/*+intl-icu.fr.yaml`, ADR 0010 § 3). Complète `lint:translations` (syntaxe) : ici, l'existence des clés.
 *
 * Seules les clés écrites en littéral sont vues ; les clés construites (statuts de commande) sont vérifiées à part.
 */
final class ClesDeTraductionFrancaisesTest extends TestCase
{
    private const RACINE_DOMAINES = ['messages', 'validators', 'emails'];

    /** @var array<string, array<string, string>>|null */
    private static ?array $catalogue = null;

    /**
     * @return array<string, array<string, string>> domaine => clé aplatie => message
     */
    private static function catalogue(): array
    {
        if (null !== self::$catalogue) {
            return self::$catalogue;
        }

        $catalogue = [];
        foreach (self::RACINE_DOMAINES as $domaine) {
            $fichier = \dirname(__DIR__, 2).'/translations/'.$domaine.'+intl-icu.fr.yaml';
            self::assertFileExists($fichier);
            $catalogue[$domaine] = self::aplatir(Yaml::parseFile($fichier));
        }

        return self::$catalogue = $catalogue;
    }

    /**
     * @param array<array-key, mixed> $tableau
     *
     * @return array<string, string>
     */
    private static function aplatir(array $tableau, string $prefixe = ''): array
    {
        $plat = [];
        foreach ($tableau as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                $plat += self::aplatir($valeur, $chemin);
            } else {
                $plat[$chemin] = (string) $valeur;
            }
        }

        return $plat;
    }

    /**
     * @param list<array{domaine: string, cle: string, source: string}> $utilisations
     *
     * @return list<string>
     */
    private static function manquantes(array $utilisations): array
    {
        $manquantes = [];
        foreach ($utilisations as $utilisation) {
            if ('security' === $utilisation['domaine']) {
                continue; // Domaine fourni par Symfony.
            }
            if (!isset(self::catalogue()[$utilisation['domaine']][$utilisation['cle']])) {
                $manquantes[] = \sprintf('%s : « %s » absente du domaine %s', $utilisation['source'], $utilisation['cle'], $utilisation['domaine']);
            }
        }

        return array_values(array_unique($manquantes));
    }

    #[Test]
    public function lesCleDesGabaritsPublicsExistentEnFrancais(): void
    {
        $racine = \dirname(__DIR__, 2).'/templates';
        $finder = (new Finder())->files()->in($racine)->name('*.twig')->notPath('admin')->notPath('bundles/EasyAdminBundle')->notPath('legal');
        $utilisations = [];

        foreach ($finder as $fichier) {
            $code = $fichier->getContents();
            $domaineParDefaut = 1 === preg_match('/\{%\s*trans_default_domain\s+\'(\w+)\'/', $code, $d) ? $d[1] : 'messages';
            preg_match_all('/\'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\'\s*\|\s*trans\b(?:\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))?/', $code, $correspondances, \PREG_SET_ORDER);
            foreach ($correspondances as $correspondance) {
                $domaine = 1 === preg_match('/,\s*\'(\w+)\'\s*\)$/', $correspondance[0], $explicite) ? $explicite[1] : $domaineParDefaut;
                $utilisations[] = ['domaine' => $domaine, 'cle' => $correspondance[1], 'source' => 'templates/'.$fichier->getRelativePathname()];
            }
        }

        self::assertGreaterThan(100, \count($utilisations), 'Le balayage des gabarits ne trouve presque aucune clé.');
        self::assertSame([], self::manquantes($utilisations));
    }

    #[Test]
    public function lesCleDeSrcExistentEnFrancais(): void
    {
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php')->notPath('Controller/Admin')->notPath('Service/Admin')->notPath('Form/Admin')->notPath('Dto/Admin');
        $utilisations = [];

        foreach ($finder as $fichier) {
            $code = $fichier->getContents();
            $source = 'src/'.$fichier->getRelativePathname();
            $cle = '\'([a-z][a-z0-9_]*(?:\.[a-z0-9_]+)+)\'';

            // trans('cle', [...], 'domaine') et new TranslatableMessage('cle', [...], 'domaine')
            preg_match_all('/(?:->trans\(|new TranslatableMessage\()\s*'.$cle.'(?:\s*,\s*(?:\[[^\]]*\]|\[\]))?(?:\s*,\s*\'(\w+)\')?/', $code, $appels, \PREG_SET_ORDER);
            foreach ($appels as $appel) {
                $utilisations[] = ['domaine' => $appel[2] ?? 'messages', 'cle' => $appel[1], 'source' => $source];
            }

            // Contraintes et options de formulaire : domaine « validators » pour les messages d'erreur, « messages » pour les libellés.
            preg_match_all('/\b(?:message|minMessage|invalid_message)(?::| =>)\s*'.$cle.'/', $code, $messages, \PREG_SET_ORDER);
            foreach ($messages as $message) {
                $utilisations[] = ['domaine' => 'validators', 'cle' => $message[1], 'source' => $source];
            }
            preg_match_all('/\'(?:label|help)\' => '.$cle.'/', $code, $libelles, \PREG_SET_ORDER);
            foreach ($libelles as $libelle) {
                $utilisations[] = ['domaine' => 'messages', 'cle' => $libelle[1], 'source' => $source];
            }
        }

        self::assertGreaterThan(30, \count($utilisations), 'Le balayage de src/ ne trouve presque aucune clé.');
        self::assertSame([], self::manquantes($utilisations));
    }

    #[Test]
    public function chaqueEtatDeCommandeADesonLibelleFrancais(): void
    {
        foreach (OrderStatus::cases() as $etat) {
            self::assertArrayHasKey('commande.statut.'.$etat->value, self::catalogue()['messages'], \sprintf('Libellé manquant pour l\'état « %s ».', $etat->value));
        }
    }

    #[Test]
    public function chaqueTransporteurEtChaqueMotifDAnnulationOntLeurLibelleFrancais(): void
    {
        foreach (Transporteur::cases() as $transporteur) {
            self::assertArrayHasKey('commande.transporteur.'.$transporteur->value, self::catalogue()['messages']);
        }
        foreach (MotifAnnulation::cases() as $motif) {
            self::assertArrayHasKey('commande.motif_annulation.'.$motif->value, self::catalogue()['messages']);
        }
    }

    #[Test]
    public function lesDouzeNomsDeNotesDuClavierExistent(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            self::assertArrayHasKey('clavier.notes.'.$i, self::catalogue()['messages']);
        }
    }
}
