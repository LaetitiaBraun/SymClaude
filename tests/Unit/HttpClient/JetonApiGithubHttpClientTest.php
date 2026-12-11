<?php

declare(strict_types=1);

namespace App\Tests\Unit\HttpClient;

use App\HttpClient\JetonApiGithubHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Le jeton GitHub n'est envoyé qu'à l'API GitHub, et seulement s'il est défini (audit de l'importmap en CI).
 */
final class JetonApiGithubHttpClientTest extends TestCase
{
    /** @var array<string, list<string>> en-têtes envoyés, par URL */
    private array $entetes = [];

    private function clientSimule(): MockHttpClient
    {
        return new MockHttpClient(function (string $methode, string $url, array $options): MockResponse {
            $this->entetes[$url] = $options['headers'];

            return new MockResponse('[]');
        });
    }

    private function autorisationEnvoyee(string $url): bool
    {
        foreach ($this->entetes[$url] ?? [] as $entete) {
            if (str_starts_with(strtolower($entete), 'authorization:')) {
                return true;
            }
        }

        return false;
    }

    #[Test]
    public function leJetonEstEnvoyeALApiGithub(): void
    {
        $client = new JetonApiGithubHttpClient($this->clientSimule(), 'jeton-de-test');

        $client->request('GET', 'https://api.github.com/advisories');

        self::assertContains('Authorization: Bearer jeton-de-test', $this->entetes['https://api.github.com/advisories']);
    }

    #[Test]
    public function leJetonNEstJamaisEnvoyeAUnAutreHote(): void
    {
        $client = new JetonApiGithubHttpClient($this->clientSimule(), 'jeton-de-test');

        $client->request('GET', 'https://cdn.jsdelivr.net/npm/a@1.0.0/+esm');
        $client->request('GET', 'https://api.github.com.example/advisories');
        $client->request('GET', 'http://api.github.com/advisories');

        self::assertFalse($this->autorisationEnvoyee('https://cdn.jsdelivr.net/npm/a@1.0.0/+esm'));
        self::assertFalse($this->autorisationEnvoyee('https://api.github.com.example/advisories'));
        self::assertFalse($this->autorisationEnvoyee('http://api.github.com/advisories'));
    }

    #[Test]
    #[DataProvider('jetonsAbsents')]
    public function sansJetonLaRequeteEstInchangee(?string $jeton): void
    {
        $client = new JetonApiGithubHttpClient($this->clientSimule(), $jeton);

        $client->request('GET', 'https://api.github.com/advisories');

        self::assertFalse($this->autorisationEnvoyee('https://api.github.com/advisories'));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function jetonsAbsents(): iterable
    {
        yield 'variable absente' => [null];
        yield 'variable vide' => [''];
    }

    #[Test]
    public function withOptionsGardeLeJeton(): void
    {
        $client = (new JetonApiGithubHttpClient($this->clientSimule(), 'jeton-de-test'))->withOptions(['timeout' => 5]);

        $client->request('GET', 'https://api.github.com/advisories');

        self::assertContains('Authorization: Bearer jeton-de-test', $this->entetes['https://api.github.com/advisories']);
    }
}
