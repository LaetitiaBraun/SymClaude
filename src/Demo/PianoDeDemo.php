<?php

declare(strict_types=1);

namespace App\Demo;

use App\Enum\FormeDePiano;
use App\Enum\Langue;
use Symfony\Component\Uid\Uuid;

/**
 * Un piano du catalogue de démo : données pures, prix en centimes (jamais de float).
 * Le français est la langue source (identifiant, tri) ; l'anglais et le japonais sont rédigés ici (ADR 0010 § 2).
 */
final readonly class PianoDeDemo
{
    /** Types de piano : français => [anglais, japonais]. */
    private const TYPES = [
        'Crapaud' => ['Baby grand', 'ベビーグランドピアノ'],
        'Quart de queue' => ['Medium grand', 'ミディアムグランドピアノ'],
        'Demi-queue' => ['Semi-concert grand', 'セミコンサートグランドピアノ'],
        'Trois-quarts de queue' => ['Three-quarter grand', 'スリークォーターグランドピアノ'],
        'Grand queue de concert' => ['Concert grand', 'コンサートグランドピアノ'],
        'Console' => ['Console piano', 'コンソールピアノ'],
        "Piano droit d'étude" => ['Studio upright', 'スタジオアップライトピアノ'],
        'Piano droit professionnel' => ['Professional upright', 'プロフェッショナルアップライトピアノ'],
        'Piano droit de concert' => ['Concert upright', 'コンサートアップライトピアノ'],
    ];

    /** Finitions : français => [anglais, japonais]. */
    private const FINITIONS = [
        'noir laqué brillant' => ['glossy black lacquer', '黒の光沢ラッカー'],
        'noyer satiné' => ['satin walnut', 'サテン仕上げのウォールナット'],
        'acajou verni' => ['varnished mahogany', 'ニス仕上げのマホガニー'],
        'blanc laqué' => ['white lacquer', '白のラッカー'],
        'palissandre poli' => ['polished rosewood', '艶出しのローズウッド'],
        'acajou de Cuba verni' => ['varnished Cuban mahogany', 'ニス仕上げのキューバ産マホガニー'],
        'noyer ancien satiné' => ['satin antique walnut', 'サテン仕上げのアンティークウォールナット'],
        'ébène poli' => ['polished ebony', '艶出しのエボニー'],
        'acajou ciré' => ['waxed mahogany', 'ワックス仕上げのマホガニー'],
    ];

    public function __construct(
        public string $nom,
        public string $type,
        /** Cote en cm : longueur d'un piano à queue, hauteur d'un piano droit. */
        public int $coteCm,
        public string $finition,
        public int $prixEnCentimes,
        public int $stock,
        public bool $actif,
        /** Rang dans le catalogue : sert à l'identifiant déterministe. */
        public int $rang,
        public string $nomEn,
        public string $nomJa,
        public FormeDePiano $forme = FormeDePiano::Queue,
    ) {
    }

    /** UUIDv7 déterministe : la même adresse `/piano/{uuid}` d'une installation à l'autre. */
    public function id(): Uuid
    {
        return IdentifiantDeDemo::uuidV7($this->nom, $this->rang);
    }

    /** Nom dans la langue demandée (le français est la langue source). */
    public function nom(Langue $langue): string
    {
        return match ($langue) {
            Langue::Francais => $this->nom,
            Langue::Anglais => $this->nomEn,
            Langue::Japonais => $this->nomJa,
        };
    }

    /** Description dans la langue demandée ; la cote reste exprimée « NNN cm » pour `VoixDePiano` (français). */
    public function description(Langue $langue = Langue::Francais): string
    {
        [$typeEn, $typeJa] = self::TYPES[$this->type] ?? throw new \LogicException(\sprintf('Type de piano de démo inconnu : « %s ».', $this->type));
        [$finitionEn, $finitionJa] = self::FINITIONS[$this->finition] ?? throw new \LogicException(\sprintf('Finition de démo inconnue : « %s ».', $this->finition));

        if (FormeDePiano::Droit === $this->forme) {
            return match ($langue) {
                Langue::Francais => \sprintf(
                    '%s de %d cm de haut, finition %s. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans.',
                    $this->type,
                    $this->coteCm,
                    $this->finition,
                ),
                Langue::Anglais => \sprintf(
                    '%s, %d cm high, %s finish. A carefully crafted instrument: action regulated in our workshop, delivered tuned. 5-year warranty.',
                    $typeEn,
                    $this->coteCm,
                    $finitionEn,
                ),
                Langue::Japonais => \sprintf(
                    '%s、高さ%dcm、仕上げは%sです。丁寧に作られた楽器で、アクションは工房で調整し、調律を済ませてお届けします。保証期間は5年です。',
                    $typeJa,
                    $this->coteCm,
                    $finitionJa,
                ),
            };
        }

        return match ($langue) {
            Langue::Francais => \sprintf(
                '%s de %d cm, finition %s. Instrument de facture soignée, mécanique réglée en atelier et livré accordé. Garantie 5 ans.',
                $this->type,
                $this->coteCm,
                $this->finition,
            ),
            Langue::Anglais => \sprintf(
                '%s, %d cm, %s finish. A carefully crafted instrument: action regulated in our workshop, delivered tuned. 5-year warranty.',
                $typeEn,
                $this->coteCm,
                $finitionEn,
            ),
            Langue::Japonais => \sprintf(
                '%s、全長%dcm、仕上げは%sです。丁寧に作られた楽器で、アクションは工房で調整し、調律を済ませてお届けします。保証期間は5年です。',
                $typeJa,
                $this->coteCm,
                $finitionJa,
            ),
        };
    }
}
