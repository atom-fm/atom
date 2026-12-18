<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalogue\ProductInput;
use App\Entity\Product;
use App\View\AtomView;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class CatalogueController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $db,
        private readonly AtomView $view,
        private readonly ValidatorInterface $validator,
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly RequestStack $requests,
    ) {}

    #[Route('/', name: 'home', methods: ['GET'])]
    #[Route('/products', name: 'products', methods: ['GET'])]
    public function index(): Response
    {
        return $this->catalogue();
    }

    #[Route('/products/new', name: 'product_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        return $request->isMethod('POST') ? $this->save($request) : $this->form(new ProductInput());
    }

    #[Route('/products/{id<\d+>}/edit', name: 'product_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $product = $this->product($id);
        if ($request->isMethod('POST')) {
            return $this->save($request, $product);
        }

        return $this->form(
            new ProductInput($product->name, $product->description, number_format($product->price_cents / 100, 2, '.', '')),
            $product,
        );
    }

    #[Route('/products/{id<\d+>}/delete', name: 'product_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, int $id): Response
    {
        $product = $this->product($id);
        if (!$request->isMethod('POST')) {
            return $this->catalogue($product);
        }

        $this->checkToken($request, 'delete-product-' . $id);
        $this->db->remove($product);
        $this->db->flush();
        $this->addFlash('product-deleted', 'Product deleted from the catalogue.');

        return $this->redirectToRoute('products', status: Response::HTTP_SEE_OTHER);
    }

    private function catalogue(?Product $deleteProduct = null): Response
    {
        $flashes = $this->requests->getSession()->getFlashBag();

        return $this->view->render('index', [
            'products' => $this->db->getRepository(Product::class)->findBy([], ['id' => 'DESC']),
            'saved' => $flashes->get('product-saved') !== [],
            'updated' => $flashes->get('product-updated') !== [],
            'deleted' => $flashes->get('product-deleted') !== [],
            'deleteProduct' => $deleteProduct,
            'deleteUrl' => $deleteProduct === null ? '' : $this->generateUrl('product_delete', ['id' => $deleteProduct->id]),
            'csrfToken' => $deleteProduct === null ? '' : $this->csrf->getToken('delete-product-' . $deleteProduct->id)->getValue(),
        ]);
    }

    private function save(Request $request, ?Product $product = null): Response
    {
        $this->checkToken($request, $this->saveToken($product));
        $input = ProductInput::fromBody($request->request->all());
        $errors = [];
        foreach ($this->validator->validate($input) as $violation) {
            $errors[$violation->getPropertyPath()][] = $violation->getMessage();
        }
        if ($errors !== []) {
            return $this->form($input, $product, $errors, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($product === null) {
            $this->db->persist(new Product($input->name, $input->description, $input->priceCents()));
        } else {
            $product->name = $input->name;
            $product->description = $input->description;
            $product->price_cents = $input->priceCents();
        }
        $this->db->flush();
        $this->addFlash($product === null ? 'product-saved' : 'product-updated', 'Product saved.');

        return $this->redirectToRoute('products', status: Response::HTTP_SEE_OTHER);
    }

    private function form(ProductInput $input, ?Product $product = null, array $errors = [], int $status = 200): Response
    {
        return $this->view->render('form', [
            'title' => $product === null ? 'Add product' : 'Edit product',
            'formUrl' => $product === null ? $this->generateUrl('product_new') : $this->generateUrl('product_edit', ['id' => $product->id]),
            'input' => $input,
            'errors' => $errors,
            'csrfToken' => $this->csrf->getToken($this->saveToken($product))->getValue(),
        ], $status);
    }

    private function saveToken(?Product $product): string
    {
        return $product === null ? 'create-product' : 'edit-product-' . $product->id;
    }

    private function checkToken(Request $request, string $id): void
    {
        $token = $request->request->all()['_csrf'] ?? null;
        if (!is_string($token) || !$this->isCsrfTokenValid($id, $token)) {
            throw new AccessDeniedHttpException('Invalid form token.');
        }
    }

    private function product(int $id): Product
    {
        return $this->db->find(Product::class, $id) ?? throw $this->createNotFoundException('Product not found.');
    }
}
