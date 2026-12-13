<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Enum\Langue;
use App\Kernel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Règles d'internationalisation du lot 1 (ADR 0010).
 */
final class RegleLangueTest extends TestCase
{
    #[Test]
    public function lEnumLangueCorrespondAuxLanguesActiveesDeSymfony(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/translation.yaml');

        self::assertSame($config['framework']['enabled_locales'], Langue::codes());
        self::assertSame($config['framework']['default_locale'], Langue::parDefaut()->value);
    }

    #[Test]
    public function chaqueRouteSensibleEstCouverteParUneRegleAccessControl(): void
    {
        $regles = Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/security.yaml')['security']['access_control'];
        $attendus = ['app_compte' => 'ROLE_USER', 'app_commande' => 'IS_AUTHENTICATED_FULLY', 'app_paiement' => 'IS_AUTHENTICATED_FULLY'];

        $noyau = new Kernel('test', true);
        $noyau->boot();
        /** @var RouterInterface $routeur */
        $routeur = $noyau->getContainer()->get('router');

        // Langues rencontrées par zone, construites à partir de Langue::codes().
        $langues = array_fill_keys(array_keys($attendus), []);
        foreach ($routeur->getRouteCollection()->all() as $nom => $route) {
            foreach ($attendus as $prefixe => $role) {
                if (!str_starts_with($nom, $prefixe)) {
                    continue;
                }
                $url = preg_replace('/\{[^}]+\}/', 'x', $route->getPath());
                $prise = null;
                foreach ($regles as $regle) {
                    if (1 === preg_match('{'.$regle['path'].'}', (string) $url)) {
                        $prise = $regle;
                        break;
                    }
                }
                self::assertNotNull($prise, \sprintf('%s (%s) n\'est couverte par aucune règle access_control.', $nom, $url));
                self::assertSame($role, $prise['roles'] ?? null, \sprintf('%s (%s) : mauvais rôle.', $nom, $url));
                foreach (Langue::codes() as $code) {
                    if (str_ends_with($nom, '.'.$code)) {
                        $langues[$prefixe][$code] = true;
                    }
                }
            }
        }
        $noyau->shutdown();

        foreach ($langues as $zone => $trouvees) {
            self::assertEqualsCanonicalizing(Langue::codes(), array_keys($trouvees), \sprintf('Toutes les langues doivent avoir une route « %s ».', $zone));
        }
    }

    #[Test]
    public function laRouteDAnnulationExisteDansChaqueLangueEtEstCouverteParLaRegleDAcces(): void
    {
        $regles = Yaml::parseFile(\dirname(__DIR__, 2).'/config/packages/security.yaml')['security']['access_control'];

        $noyau = new Kernel('test', true);
        $noyau->boot();
        /** @var RouterInterface $routeur */
        $routeur = $noyau->getContainer()->get('router');
        $routes = $routeur->getRouteCollection();

        foreach (Langue::codes() as $code) {
            $route = $routes->get('app_commande_annuler.'.$code);
            self::assertNotNull($route, \sprintf('La route app_commande_annuler.%s doit exister.', $code));
            self::assertSame(['POST'], $route->getMethods(), 'L\'annulation n\'accepte que POST.');
            $url = (string) preg_replace('/\{[^}]+\}/', 'x', $route->getPath());
            $prise = null;
            foreach ($regles as $regle) {
                if (1 === preg_match('{'.$regle['path'].'}', $url)) {
                    $prise = $regle;
                    break;
                }
            }
            self::assertNotNull($prise, \sprintf('%s n\'est couverte par aucune règle access_control.', $url));
            self::assertSame('IS_AUTHENTICATED_FULLY', $prise['roles'] ?? null, \sprintf('%s exige une authentification complète.', $url));
        }
        $noyau->shutdown();
    }
}
