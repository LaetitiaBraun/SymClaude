<?php

declare(strict_types=1);

namespace App\Tests\Unit\Demo;

use App\Demo\PianoDeDemo;
use App\Enum\FormeDePiano;
use App\Enum\Langue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PianoDeDemo::class)]
final class PianoDeDemoTest extends TestCase
{
    private function droit(): PianoDeDemo
    {
        return new PianoDeDemo('Maison Valdorne Solfège 116', "Piano droit d'étude", 116, 'acajou verni', 629_000, 3, true, 15, 'Maison Valdorne Solfège 116', 'ソルフェージュ 116', FormeDePiano::Droit);
    }

    private function aQueue(): PianoDeDemo
    {
        return new PianoDeDemo('Atelier Kerlouan K155', 'Crapaud', 155, 'noyer satiné', 1_890_000, 3, true, 1, 'Atelier Kerlouan K155', 'ケルーアン K155');
    }

    #[Test]
    public function laDescriptionDuPianoDroitCiteLaHauteurDansLesTroisLangues(): void
    {
        $piano = $this->droit();

        self::assertStringContainsString('116 cm', $piano->description(Langue::Francais));
        self::assertStringContainsString('116 cm high', $piano->description(Langue::Anglais));
        self::assertStringContainsString('116cm', $piano->description(Langue::Japonais));
        self::assertStringContainsString('de haut', $piano->description(Langue::Francais));
    }

    #[Test]
    public function lesDescriptionsDesPianosAQueueSontInchangeesAuCaractereDePres(): void
    {
        $piano = $this->aQueue();

        self::assertSame(
            'Crapaud de 155 cm, finition noyer satiné. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans.',
            $piano->description(Langue::Francais),
        );
        self::assertSame(
            'Baby grand, 155 cm, satin walnut finish. A carefully crafted instrument: action regulated in our workshop, delivered tuned. 5-year warranty.',
            $piano->description(Langue::Anglais),
        );
        self::assertSame(
            'ベビーグランドピアノ、全長155cm、仕上げはサテン仕上げのウォールナットです。丁寧に作られた楽器で、アクションは工房で調整し、調律を済ませてお届けします。保証期間は5年です。',
            $piano->description(Langue::Japonais),
        );
    }

    #[Test]
    public function laFormeParDefautEstLaQueue(): void
    {
        self::assertSame(FormeDePiano::Queue, $this->aQueue()->forme);
    }
}
