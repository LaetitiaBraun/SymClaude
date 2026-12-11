<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogueController extends AbstractController
{
    private const PER_PAGE = 12;

    public function __construct(
        private readonly ProductRepository $products,
        private readonly CategoryRepository $categories,
    ) {
    }

    #[Route('/', name: 'app_catalogue', methods: ['GET'])]
    public function index(#[MapQueryString] CatalogueQuery $query = new CatalogueQuery()): Response
    {
        $categorie = null;
        if (null !== $query->categorie) {
            $categorie = $this->categories->findOneBySlug($query->categorie)
                ?? throw new NotFoundHttpException('Catégorie inexistante.');
        }

        $paginator = $this->products->findActivePaginated($query->page, self::PER_PAGE, $categorie);
        $pageCount = max(1, (int) ceil(\count($paginator) / self::PER_PAGE));

        // Page hors bornes : 404 (sauf la première, qui peut être vide).
        if ($query->page > $pageCount) {
            throw new NotFoundHttpException('Page inexistante.');
        }

        return $this->render('catalogue/index.html.twig', [
            'products' => $paginator,
            'categorie' => $categorie,
            'categories' => $this->categories->findAvecPianosActifs(),
            'page' => $query->page,
            'pageCount' => $pageCount,
        ]);
    }

    #[Route('/piano/{id}', name: 'app_piano_detail', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function detail(
        #[MapEntity(expr: 'repository.findActiveById(id)')] Product $product,
    ): Response {
        return $this->render('catalogue/detail.html.twig', ['product' => $product]);
    }
}
