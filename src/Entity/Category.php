<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FormeDePiano;
use App\Enum\Langue;
use App\Repository\CategoryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie de pianos, gérée dans le back-office.
 */
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'category')]
#[ORM\UniqueConstraint(name: 'UNIQ_CATEGORY_NAME', columns: ['name'])]
#[ORM\UniqueConstraint(name: 'UNIQ_CATEGORY_SLUG', columns: ['slug'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['name'], message: 'Cette catégorie existe déjà.')]
#[UniqueEntity(fields: ['slug'], message: 'Ce slug est déjà utilisé par une autre catégorie.')]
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

    /**
     * Identifiant d'URL du filtre du catalogue (`?categorie=…`) : français ASCII, jamais recalculé au renommage
     * (les liens partagés survivent). Calculé depuis le nom à l'enregistrement s'il est vide (ADR 0011 § 1).
     */
    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', message: 'Le slug ne contient que des minuscules, des chiffres et des tirets.')]
    private ?string $slug = null;

    /** Forme des pianos de la catégorie : pilote le son (et l'image de démo). */
    #[ORM\Column(length: 16, enumType: FormeDePiano::class)]
    private FormeDePiano $forme = FormeDePiano::Queue;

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

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getForme(): FormeDePiano
    {
        return $this->forme;
    }

    public function setForme(FormeDePiano $forme): static
    {
        $this->forme = $forme;

        return $this;
    }

    /** Repli côté serveur : slug calculé depuis le nom français à la création s'il n'a pas été saisi. */
    #[ORM\PrePersist]
    public function completerLeSlug(): void
    {
        if (null === $this->slug || '' === trim($this->slug)) {
            $this->slug = substr(strtolower((new AsciiSlugger('fr'))->slug((string) $this->name)->toString()), 0, 100);
        }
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
