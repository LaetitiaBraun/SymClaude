<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    public function findOneBySlug(string $slug): ?Category
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Catégories ayant au moins un piano actif, triées par nom français (ADR 0011 § 2).
     *
     * @return list<Category>
     */
    public function findAvecPianosActifs(): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('EXISTS (SELECT 1 FROM '.Product::class.' p WHERE p.category = c AND p.active = true)')
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
