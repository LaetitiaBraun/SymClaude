<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\OrderItem;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Test d'architecture (ADR 0005) : seules les propriétés scalaires (int, string, bool, nullables
 * compris) peuvent être `readonly` dans les entités ; objets et associations ne le peuvent pas,
 * car Doctrine 3.8 (objets paresseux natifs) fait alors échouer l'hydratation et `refresh()`.
 */
final class ProprietesReadonlyDesEntitesTest extends TestCase
{
    #[Test]
    public function seulesLesProprietesScalairesPeuventEtreReadonly(): void
    {
        $fautes = [];
        foreach (glob(\dirname(__DIR__, 3).'/src/Entity/*.php') ?: [] as $fichier) {
            $classe = 'App\\Entity\\'.basename($fichier, '.php');
            if (!class_exists($classe)) {
                continue;
            }
            $reflexion = new \ReflectionClass($classe);
            if ([] === $reflexion->getAttributes(ORM\Entity::class)) {
                continue;
            }

            foreach ($reflexion->getProperties() as $propriete) {
                if (!$propriete->isReadOnly()) {
                    continue;
                }
                $type = $propriete->getType();
                if (!$type instanceof \ReflectionNamedType || !$type->isBuiltin() || !\in_array($type->getName(), ['int', 'string', 'bool'], true)) {
                    $fautes[] = \sprintf('%s::$%s est readonly mais de type %s', $classe, $propriete->getName(), (string) $type);
                }
            }
        }

        self::assertSame([], $fautes, 'Propriété readonly non scalaire interdite dans une entité (ADR 0005).');
    }

    #[Test]
    public function leSnapshotDeOrderItemResteReadonly(): void
    {
        foreach (['productName', 'productImage', 'unitPriceInCents', 'quantity'] as $nom) {
            self::assertTrue((new \ReflectionProperty(OrderItem::class, $nom))->isReadOnly(), \sprintf('OrderItem::$%s doit rester readonly (ADR 0003).', $nom));
        }
    }
}
