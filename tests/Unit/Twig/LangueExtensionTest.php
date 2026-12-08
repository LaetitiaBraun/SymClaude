<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\LangueExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(LangueExtension::class)]
final class LangueExtensionTest extends TestCase
{
    /**
     * @param array<string, mixed> $requete
     */
    private function extension(array $requete, UrlGeneratorInterface $generateur): LangueExtension
    {
        $request = Request::create('/piano/x', 'GET', $requete);
        $request->attributes->set('_route', 'app_piano_detail');
        $request->attributes->set('_route_params', ['id' => 'x']);
        $pile = new RequestStack();
        $pile->push($request);

        return new LangueExtension($pile, $generateur);
    }

    #[Test]
    public function seuleLaPageEstRecopieeDansLesLiens(): void
    {
        $recus = [];
        $generateur = $this->createStub(UrlGeneratorInterface::class);
        $generateur->method('generate')->willReturnCallback(static function (string $route, array $params) use (&$recus): string {
            $recus[] = [$route, $params];

            return '/x';
        });

        $this->extension(['page' => '2', '_fragment' => 'x', 'foo' => 'bar', '_locale' => 'zz'], $generateur)->languesDisponibles();

        self::assertNotSame([], $recus);
        foreach ($recus as [$route, $params]) {
            self::assertSame('app_piano_detail', $route);
            self::assertSame('2', $params['page']);
            self::assertArrayNotHasKey('_fragment', $params);
            self::assertArrayNotHasKey('foo', $params);
            self::assertContains($params['_locale'], ['fr', 'en', 'ja']);
        }
    }

    #[Test]
    public function uneUrlVideRepliSurLAccueilDeLaLangue(): void
    {
        $generateur = $this->createStub(UrlGeneratorInterface::class);
        $generateur->method('generate')->willReturnCallback(
            static fn (string $route): string => 'app_catalogue' === $route ? '/accueil' : '',
        );

        $langues = $this->extension([], $generateur)->languesDisponibles();

        foreach ($langues as $langue) {
            self::assertSame('/accueil', $langue['url']);
        }
        foreach ($this->extension([], $generateur)->liensHreflang() as $lien) {
            self::assertSame('/accueil', $lien['url']);
        }
    }
}
