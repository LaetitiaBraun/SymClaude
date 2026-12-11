<?php

declare(strict_types=1);

namespace App\HttpClient;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Authentifie auprès de l'API GitHub les requêtes du client HTTP d'AssetMapper.
 *
 * `importmap:audit` interroge `https://api.github.com/advisories` sans jeton : l'API limite alors à 60 requêtes
 * par heure et par adresse IP, et les runners GitHub Actions partagent leurs adresses ; l'audit échouait donc
 * par intermittence en CI (403 ou 429). Lorsque la variable d'environnement `GITHUB_TOKEN` est définie (en CI
 * seulement, jeton du workflow en lecture seule), elle est envoyée en `Authorization: Bearer`, uniquement vers
 * `https://api.github.com/` ; sinon (dev, test, production), le client est inchangé.
 */
#[AsDecorator('asset_mapper.http_client')]
final class JetonApiGithubHttpClient implements HttpClientInterface
{
    private const API_GITHUB = 'https://api.github.com/';

    public function __construct(
        #[AutowireDecorated]
        private readonly HttpClientInterface $client,
        #[Autowire(env: 'default::GITHUB_TOKEN')]
        private readonly ?string $jeton = null,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        if (null !== $this->jeton && '' !== $this->jeton && str_starts_with($url, self::API_GITHUB)) {
            $entetes = $options['headers'] ?? [];
            if (\is_array($entetes)) {
                $entetes['Authorization'] = 'Bearer '.$this->jeton;
                $options['headers'] = $entetes;
            }
        }

        return $this->client->request($method, $url, $options);
    }

    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->client->stream($responses, $timeout);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function withOptions(array $options): static
    {
        return new static($this->client->withOptions($options), $this->jeton);
    }
}
