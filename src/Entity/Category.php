<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Langue;
use App\Repository\CategoryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie de pianos, gérée dans le back-office.
 */
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'category')]
#[ORM\UniqueConstraint(name: 'UNIQ_CATEGORY_NAME', columns: ['name'])]
#[UniqueEntity(fields: ['name'], message: 'Cette catégorie existe déjà.')]
class Category implements \Stringable
{
    /**
     * UUIDv7 immuable par encapsulation (aucun setter). Pas de `readonly` : Doctrine
     * réécrit l'identifiant en initialisant un objet paresseux natif (ADR 0001, amendement).
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    /** Traductions facultatives, sans contrainte d'unicité (seul le nom français est unique) ; repli sur le français. */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $nameEn = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $nameJa = null;

    public function __construct()
    {
        $this->id = new UuidV7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getNameEn(): ?string
    {
        return $this->nameEn;
    }

    public function setNameEn(?string $nameEn): static
    {
        $this->nameEn = $nameEn;

        return $this;
    }

    public function getNameJa(): ?string
    {
        return $this->nameJa;
    }

    public function setNameJa(?string $nameJa): static
    {
        $this->nameJa = $nameJa;

        return $this;
    }

    /**
     * Nom dans la langue demandée ; repli sur le français si la traduction est absente ou vide.
     */
    public function getLocalizedName(Langue $langue): ?string
    {
        return Langue::Francais === $this->getLangueDuNom($langue) ? $this->name : $this->traduction($langue);
    }

    /** Langue réellement affichée (français en cas de repli) : sert à l'attribut `lang`. */
    public function getLangueDuNom(Langue $langue): Langue
    {
        $traduit = $this->traduction($langue);

        return null !== $traduit && '' !== trim($traduit) ? $langue : Langue::Francais;
    }

    /**
     * Langues (hors français) auxquelles il manque une traduction du nom.
     *
     * @return list<Langue>
     */
    public function getLanguesSansTraduction(): array
    {
        return array_values(array_filter(
            [Langue::Anglais, Langue::Japonais],
            fn (Langue $langue): bool => Langue::Francais === $this->getLangueDuNom($langue),
        ));
    }

    private function traduction(Langue $langue): ?string
    {
        return match ($langue) {
            Langue::Anglais => $this->nameEn,
            Langue::Japonais => $this->nameJa,
            Langue::Francais => null,
        };
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
