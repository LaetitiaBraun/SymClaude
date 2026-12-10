<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Enum\Langue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Les catalogues anglais et japonais ont exactement les mêmes clés que le français (langue source), pour les
 * trois domaines, et chaque message porte les mêmes paramètres ICU (ADR 0010 § 3). Complète `lint:translations`
 * (syntaxe) et `debug:translation --only-missing` (CI).
 */
final class TraductionsCompletesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function catalogues(): iterable
    {
        foreach (['messages', 'validators', 'emails'] as $domaine) {
            foreach (['en', 'ja'] as $langue) {
                yield $domaine.' / '.$langue => [$domaine, $langue];
            }
        }
    }

    #[Test]
    #[DataProvider('catalogues')]
    public function leCatalogueALesMemesClesQueLeFrancais(string $domaine, string $langue): void
    {
        $source = self::charger($domaine, 'fr');
        $cible = self::charger($domaine, $langue);

        self::assertSame([], array_values(array_diff(array_keys($source), array_keys($cible))), 'Clés absentes en '.$langue);
        self::assertSame([], array_values(array_diff(array_keys($cible), array_keys($source))), 'Clés en trop en '.$langue);
    }

    #[Test]
    #[DataProvider('catalogues')]
    public function leCatalogueGardeLesMemesParametresIcuQueLeFrancais(string $domaine, string $langue): void
    {
        $source = self::charger($domaine, 'fr');
        $cible = self::charger($domaine, $langue);
        $differences = [];

        foreach ($source as $cle => $message) {
            if (!isset($cible[$cle])) {
                continue;
            }
            $attendus = self::parametres($message);
            $obtenus = self::parametres($cible[$cle]);
            if ($attendus !== $obtenus) {
                $differences[] = \sprintf('%s : {%s} attendus, {%s} trouvés', $cle, implode(', ', $attendus), implode(', ', $obtenus));
            }
            self::assertNotSame('', trim($cible[$cle]), $cle.' est vide en '.$langue);
        }

        self::assertSame([], $differences);
    }

    #[Test]
    public function toutesLesLanguesActiveesOntUnCatalogue(): void
    {
        foreach (Langue::cases() as $langue) {
            foreach (['messages', 'validators', 'emails'] as $domaine) {
                self::assertFileExists(\dirname(__DIR__, 2).'/translations/'.$domaine.'+intl-icu.'.$langue->value.'.yaml');
            }
        }
    }

    #[Test]
    public function lesNomsDeNotesDifferentSelonLaLangue(): void
    {
        $fr = self::charger('messages', 'fr');
        $en = self::charger('messages', 'en');
        $ja = self::charger('messages', 'ja');

        self::assertSame('Do dièse', $fr['clavier.notes.1']);
        self::assertSame('C sharp', $en['clavier.notes.1']);
        self::assertSame('ド♯', $ja['clavier.notes.1']);
        self::assertSame('La', $fr['clavier.notes.9']);
        self::assertSame('A', $en['clavier.notes.9']);
        self::assertSame('ラ', $ja['clavier.notes.9']);
    }

    /**
     * @return array<string, string> clé aplatie => message
     */
    private static function charger(string $domaine, string $langue): array
    {
        $fichier = \dirname(__DIR__, 2).'/translations/'.$domaine.'+intl-icu.'.$langue.'.yaml';
        self::assertFileExists($fichier);

        return self::aplatir(Yaml::parseFile($fichier));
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
     * Noms des paramètres ICU d'un message, y compris ceux des branches d'un pluriel (triés, sans doublon).
     *
     * @return list<string>
     */
    private static function parametres(string $message): array
    {
        $noms = [];
        self::collecter($message, $noms);
        sort($noms);

        return array_values(array_unique($noms));
    }

    /**
     * @param list<string> $noms
     */
    private static function collecter(string $texte, array &$noms): void
    {
        $longueur = \strlen($texte);
        for ($i = 0; $i < $longueur; ++$i) {
            if ('{' !== $texte[$i]) {
                continue;
            }
            $fin = self::accoladeFermante($texte, $i);
            $contenu = substr($texte, $i + 1, $fin - $i - 1);
            $virgule = strpos($contenu, ',');
            if (false === $virgule) {
                $noms[] = trim($contenu);
            } else {
                $noms[] = trim(substr($contenu, 0, $virgule));
                // Branches « sélecteur {texte} » : on analyse le texte de chacune.
                $reste = substr($contenu, $virgule + 1);
                $reste = substr($reste, (int) strpos($reste, ',') + 1);
                for ($j = 0, $n = \strlen($reste); $j < $n; ++$j) {
                    if ('{' === $reste[$j]) {
                        $finBranche = self::accoladeFermante($reste, $j);
                        self::collecter(substr($reste, $j + 1, $finBranche - $j - 1), $noms);
                        $j = $finBranche;
                    }
                }
            }
            $i = $fin;
        }
    }

    private static function accoladeFermante(string $texte, int $ouvrante): int
    {
        $profondeur = 0;
        for ($i = $ouvrante, $n = \strlen($texte); $i < $n; ++$i) {
            if ('{' === $texte[$i]) {
                ++$profondeur;
            } elseif ('}' === $texte[$i] && 0 === --$profondeur) {
                return $i;
            }
        }

        self::fail('Accolade non fermée : '.$texte);
    }
}
