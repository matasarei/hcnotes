<?php

namespace App\Controller;

use App\Repository\ArticleRepository;
use App\Service\ArticleSearch;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class WebController extends AbstractController
{
    public function __construct(
        private readonly ArticleRepository $repository,
        private readonly ArticleSearch $search,
    ) {
    }

    #[Route('/', name: 'home')]
    public function index(): Response
    {
        return $this->render('index.html.twig', [
            'articles' => $this->withTags($this->repository->findPinned()),
            'total'    => $this->repository->count(),
        ]);
    }

    #[Route('/articles', name: 'articles', methods: ['GET'])]
    public function articles(Request $request): Response
    {
        // Cut as ArticleSearch cuts it, so the page shows the query that was searched.
        $query = trim(mb_substr(trim($request->query->getString('q')), 0, ArticleSearch::MAX_QUERY_LENGTH));
        $articles = $query === '' ? $this->repository->findAll() : $this->search->search($query);

        return $this->render('articles.html.twig', [
            'articles' => $this->withTags($articles),
            'q'        => $query,
        ]);
    }

    #[Route('/about', name: 'about')]
    public function about(): Response
    {
        return $this->render('about.html.twig');
    }

    #[Route('/article/{slug}', name: 'article_show', requirements: ['slug' => '.+'])]
    public function show(string $slug): Response
    {
        $article = $this->repository->findBySlug($slug);

        if ($article === null) {
            throw $this->createNotFoundException("Article '{$slug}' not found.");
        }

        $article['tagsArray'] = $article['tags'] ? explode(',', $article['tags']) : [];

        return $this->render('article.html.twig', ['article' => $article]);
    }

    private function withTags(array $articles): array
    {
        return array_map(function (array $row) {
            $row['tagsArray'] = $row['tags'] ? explode(',', $row['tags']) : [];
            return $row;
        }, $articles);
    }
}
