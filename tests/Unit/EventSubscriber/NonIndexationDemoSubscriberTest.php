<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\NonIndexationDemoSubscriber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(NonIndexationDemoSubscriber::class)]
final class NonIndexationDemoSubscriberTest extends TestCase
{
    private function reponse(bool $demo, int $typeRequete = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $reponse = new Response();
        (new NonIndexationDemoSubscriber($demo))->onResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), new Request(), $typeRequete, $reponse));

        return $reponse;
    }

    #[Test]
    public function lEnTeteEstPoseQuandLaDemoEstActive(): void
    {
        self::assertSame('noindex, nofollow', $this->reponse(true)->headers->get('X-Robots-Tag'));
    }

    #[Test]
    public function aucunEnTeteQuandLaDemoEstDesactivee(): void
    {
        self::assertFalse($this->reponse(false)->headers->has('X-Robots-Tag'));
    }

    #[Test]
    public function lesSousRequetesNeSontPasModifiees(): void
    {
        self::assertFalse($this->reponse(true, HttpKernelInterface::SUB_REQUEST)->headers->has('X-Robots-Tag'));
    }
}
