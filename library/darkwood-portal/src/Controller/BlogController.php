<?php

declare(strict_types=1);

namespace App\Controller;

use App\Commerce\ArticleRights;
use App\Commerce\DarkPlans;
use App\Commerce\WalletAccess;
use App\Entity\Article;
use App\Entity\CommentArticle;
use App\Entity\User;
use App\Enum\ArticleReactionEmoji;
use App\Enum\ArticleType;
use App\Form\CommentType;
use App\Http\PageNumber;
use App\Markdown\DarkwoodEmbedExtension;
use App\Repository\ArticleRepository;
use App\Repository\TagRepository;
use App\Service\ArticleReactionService;
use App\Service\BlogArticleService;
use App\Service\CommentService;
use App\Service\DarkwoodEntitlementService;
use App\Validator\Constraints\PaginationDTO;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

use function is_string;

#[Route(host: '%blog_host%')]
class BlogController extends AbstractController
{
    use PortalUser;

    public function __construct(
        private readonly CommonController $commonController,
        private readonly TranslatorInterface $translator,
        private readonly PaginatorInterface $paginator,
        private readonly BlogArticleService $articleService,
        private readonly CommentService $commentService,
        private readonly DarkwoodEntitlementService $entitlementService,
        private readonly ArticleReactionService $articleReactionService,
    ) {}

    #[Route(path: ['fr' => '/fr', 'en' => '/', 'de' => '/de'], name: 'blog_home', defaults: ['ref' => 'home'])]
    public function home(Request $request, #[MapQueryString] ?PaginationDTO $pagination, $ref): Response
    {
        $page = $this->commonController->getPage($request, $ref);
        $query = $this->articleService->findActivesQueryBuilder($request->getLocale());
        $request->query->set('sort', $pagination->sort ?? '');

        $articles = $this->paginator->paginate($query, $pagination->page ?? 1, 10);
        $lastAutoArticle = $this->articleService->findLatestAutoArticle($request->getLocale());
        $lastWatchArticle = $this->articleService->findLatestWatchArticle($request->getLocale());
        $lastReleaseArticle = $this->articleService->findLatestReleaseArticle($request->getLocale());
        $lastCreatorArticle = $this->articleService->findLatestCreatorArticle($request->getLocale());
        $reactionArticles = array_values(array_filter([$lastAutoArticle, $lastWatchArticle, $lastReleaseArticle, $lastCreatorArticle]));
        foreach ($articles as $article) {
            $reactionArticles[] = $article;
        }

        return $this->render('blog/pages/home.html.twig', [
            'page' => $page,
            'articles' => $articles,
            'lastAutoArticle' => $lastAutoArticle,
            'lastWatchArticle' => $lastWatchArticle,
            'lastReleaseArticle' => $lastReleaseArticle,
            'lastCreatorArticle' => $lastCreatorArticle,
            'reactionSummaries' => $this->buildReactionSummaries($reactionArticles),
            'reactionEmojis' => $this->articleReactionService->getAvailableEmojis(),
            'showLinks' => true,
        ]);
    }

    #[Route(
        path: ['fr' => '/fr/{section}', 'en' => '/{section}', 'de' => '/de/{section}'],
        name: 'blog_section',
        requirements: ['section' => 'auto|watch|release|creator'],
    )]
    public function section(Request $request, ArticleType $section, #[MapQueryString] ?PaginationDTO $pagination): Response
    {
        $page = $this->commonController->getPage($request, $section === ArticleType::Auto ? 'home' : $section->value);
        $locale = $request->getLocale();
        $query = match ($section) {
            ArticleType::Auto => $this->articleService->findActivesQueryBuilder($locale, type: ArticleType::Auto),
            ArticleType::Watch => $this->articleService->findWatchActivesQueryBuilder($locale),
            ArticleType::Release => $this->articleService->findReleaseActivesQueryBuilder($locale),
            ArticleType::Creator => $this->articleService->findCreatorActivesQueryBuilder($locale),
            default => throw $this->createNotFoundException(),
        };
        $articles = $this->paginator->paginate($query, $pagination->page ?? 1, 10);

        return $this->render('blog/pages/home.html.twig', [
            'page' => $page,
            'articles' => $articles,
            'reactionSummaries' => $this->buildReactionSummaries(iterator_to_array($articles)),
            'reactionEmojis' => $this->articleReactionService->getAvailableEmojis(),
            'showLinks' => true,
        ]);
    }

    #[Route(path: ['fr' => '/fr/tags', 'en' => '/tags', 'de' => '/de/tags'], name: 'blog_tags', methods: ['GET'])]
    public function tags(Request $request, TagRepository $tags): Response
    {
        return $this->render('blog/pages/tags.html.twig', [
            'page' => $this->commonController->getPage($request, 'home'),
            'tags' => $tags->findPublishedSummaries($request->getLocale()),
        ]);
    }

    #[Route(
        path: ['fr' => '/fr/tag/{id}', 'en' => '/tag/{id}', 'de' => '/de/tag/{id}'],
        name: 'blog_tag',
        requirements: ['id' => '[1-9][0-9]{0,9}'],
        methods: ['GET'],
    )]
    public function tag(Request $request, int $id, TagRepository $tags, ArticleRepository $articles, #[MapQueryString] ?PaginationDTO $pagination): Response
    {
        $locale = $request->getLocale();
        $tag = $tags->findPublishedSummaries($locale, $id)[0] ?? throw $this->createNotFoundException();
        $listed = $this->paginator->paginate($articles->findPublishedByTagQueryBuilder($id, $locale), $pagination->page ?? 1, 10);

        return $this->render('blog/pages/tag.html.twig', [
            'page' => $this->commonController->getPage($request, 'home'),
            'tag' => $tag,
            'tag_locales' => $tags->findPublishedLocales($id),
            'articles' => $listed,
            'reactionSummaries' => $this->buildReactionSummaries(iterator_to_array($listed)),
            'reactionEmojis' => $this->articleReactionService->getAvailableEmojis(),
            'showLinks' => true,
        ]);
    }

    #[Route(path: ['fr' => '/fr/mentions-legales', 'en' => '/legal-mentions', 'de' => '/de/impressum'], name: 'blog_legal_mention', defaults: ['ref' => 'legal_mention'])]
    public function legalMention(Request $request, $ref): Response
    {
        $response = $this->commonController->legalMention($request, $ref);
        $sessionCookieName = $request->hasSession() ? $request->getSession()->getName() : session_name();
        $hasPrivateContext = $request->headers->has('Authorization')
            || $request->cookies->has($sessionCookieName)
            || $request->cookies->has('REMEMBERME');

        if ($hasPrivateContext) {
            $response->headers->set('Cache-Control', 'private, max-age=0, must-revalidate');

            return $response;
        }

        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, '1');

        return $response
            ->setPublic()
            ->setMaxAge(0)
            ->setSharedMaxAge(300)
        ;
    }

    #[Route(path: ['fr' => '/fr/plan-du-site', 'en' => '/sitemap', 'de' => '/de/sitemap'], name: 'blog_sitemap', defaults: ['ref' => 'sitemap'])]
    public function sitemap(Request $request, $ref): Response
    {
        return $this->commonController->sitemap($request, $ref);
    }

    #[Route(path: ['fr' => '/fr/sitemap.xml', 'en' => '/sitemap.xml', 'de' => '/de/sitemap.xml'], name: 'blog_sitemap_xml')]
    public function sitemapXml(Request $request): Response
    {
        return $this->commonController->sitemapXml($request);
    }

    #[Route(path: ['fr' => '/fr/rss', 'en' => '/rss', 'de' => '/de/rss'], name: 'blog_rss')]
    public function rss(Request $request): Response
    {
        return $this->commonController->rss($request);
    }

    #[Route(path: ['fr' => '/fr/contact', 'en' => '/contact', 'de' => '/de/kontakt'], name: 'blog_contact', defaults: ['ref' => 'contact'])]
    public function contact(Request $request, $ref): Response
    {
        return $this->commonController->contact($request, $ref);
    }

    #[Route(path: ['fr' => '/fr/article/{slug}', 'en' => '/article/{slug}', 'de' => '/de/article/{slug}'], name: 'blog_article', defaults: ['ref' => 'article', 'slug' => null])]
    public function article(Request $request, $ref, $slug, ArticleRights $rights, WalletAccess $wallet): Response
    {
        if ($request->query->get('sort') && $request->query->get('sort') !== 'a.created') {
            throw $this->createNotFoundException('Sort query is not allowed');
        }

        $page = $this->commonController->getPage($request, $ref);
        $article = $this->articleService->findOneBySlug($slug, $request->getLocale());
        if (!$article instanceof Article) {
            // The first five 2026 Advent editions were shared under their original series name.
            if ($request->isMethodSafe() && is_string($slug) && preg_match('/^darkwood-daily-(0[1-5]-.+)$/D', $slug, $legacy)) {
                $canonicalSlug = 'darkwood-adventofcode-' . $legacy[1];
                if ($this->articleService->findOneBySlug($canonicalSlug, $request->getLocale()) instanceof Article) {
                    return $this->redirectToRoute('blog_article', ['slug' => $canonicalSlug], Response::HTTP_MOVED_PERMANENTLY);
                }
            }

            throw $this->createNotFoundException('Article not found !');
        }

        if ($request->query->get('reader') === '1') {
            $translation = $article->getOneTranslation($request->getLocale());
            $created = $article->getCreated();
            if (!$request->isMethodSafe() || $article->isPremium() || !$translation->getActive()
                || $translation->getLocale() !== $request->getLocale() || $translation->getSlug() !== $slug
                || !$created instanceof DateTimeInterface || $created > new DateTimeImmutable()) {
                throw $this->createNotFoundException();
            }

            $response = $this->render('blog/pages/reader.html.twig', ['translation' => $translation]);
            $response->headers->set('Content-Security-Policy', DarkwoodEmbedExtension::FRAME_POLICY
                . "; frame-ancestors 'self'; base-uri 'none'; form-action 'none'; script-src 'self'");
            $response->headers->set('X-Robots-Tag', 'noindex');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        $uid = $wallet->eligible() ? $this->portalUser()?->getUuid() : null;
        $id = (int) $article->getId();
        $premium = $this->entitlementService->isPremium($this->portalUser());
        $owned = $uid && $article->isPremium() && $rights->has($uid, $id);
        $sale = $uid && !$owned && !$premium && !$this->isGranted('ROLE_SUPER_ADMIN') && $rights->available($id);
        if ($request->isMethod('POST') && $request->request->has('unlock')) {
            if (!$uid || !$this->isCsrfTokenValid('read.' . $uid . '.' . $id, $request->request->getString('token'))) {
                throw $this->createAccessDeniedException();
            }
            if ($sale) {
                try {
                    $rights->buy($uid, $id, $request->request->getInt('unlock'));
                } catch (DomainException) {
                    return new Response('Balance or price changed', 409);
                }
            }

            return $this->redirectToRoute('blog_article', ['slug' => $slug]);
        }
        $comment = new CommentArticle();
        $comment->setUser($this->portalUser());
        $comment->setPage($page->getPage());
        $comment->setArticle($article);

        $form = $this->createForm(CommentType::class, $comment);
        if ('POST' === $request->getMethod()) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $this->commentService->save($comment);
                $this->container->get('request_stack')->getSession()->getFlashBag()->add('success', $this->translator->trans('common.comment.submited'));

                return $this->redirectToRoute('blog_article', ['slug' => $article->getOneTranslation($request->getLocale())->getSlug()]);
            }
        }

        $query = $this->commentService->findActiveCommentByArticleQuery($article);
        $comments = $this->paginator->paginate($query, PageNumber::fromRequest($request, 10), 10);

        $isPremiumUser = $premium || $owned;

        $translation = $article->getOneTranslation($request->getLocale());
        $safeMarkdown = DarkwoodEmbedExtension::usedIn((string) $translation->getContent())
            || DarkwoodEmbedExtension::usedIn((string) $translation->getPremiumContent());
        $videoId = $article->getMetadata()['youtube_short_id'] ?? null;
        $articleVideo = DarkwoodEmbedExtension::isYouTubeVideoId($videoId)
            ? '```darkwood-embed
' . json_encode([
                'type' => 'youtube',
                'url' => 'https://www.youtube.com/watch?v=' . $videoId,
                'title' => mb_substr($translation->getTitle(), 0, 160),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . '
```'
            : null;
        $response = $this->render('blog/pages/article.html.twig', [
            'page' => $page,
            'article' => $article,
            'entity' => $translation,
            'safeMarkdown' => $safeMarkdown,
            'articleVideo' => $articleVideo,
            'showLinks' => true,
            'form' => $form,
            'comments' => $comments,
            'isPremiumUser' => $isPremiumUser,
            'quote' => $sale ? ['balance' => $rights->summary($uid)['total'], 'price' => DarkPlans::price(), 'key' => 'read.' . $uid . '.' . $id] : null,
            'reactionSummary' => $this->articleReactionService->getSummary($article, $this->portalUser()),
            'reactionEmojis' => $this->articleReactionService->getAvailableEmojis(),
            'relatedArticles' => $this->articleService->findRelatedArticles($article, $request->getLocale(), 4),
        ]);

        if ($article->isPremium()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        if ($safeMarkdown || null !== $articleVideo) {
            $response->headers->set('Content-Security-Policy', DarkwoodEmbedExtension::FRAME_POLICY);
        }

        return $response;
    }

    #[Route(path: ['fr' => '/fr/article/{slug}/reactions', 'en' => '/article/{slug}/reactions', 'de' => '/de/article/{slug}/reactions'], name: 'blog_article_reaction', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function toggleArticleReaction(Request $request, string $slug): JsonResponse
    {
        if (!$this->isCsrfTokenValid('article_reaction', (string) $request->request->get('_token'))) {
            return new JsonResponse(['error' => 'Invalid CSRF token.'], Response::HTTP_BAD_REQUEST);
        }

        $emoji = ArticleReactionEmoji::tryFromRequest($request->request->getString('emoji'));
        if (!$emoji instanceof ArticleReactionEmoji) {
            return new JsonResponse(['error' => 'Invalid emoji.'], Response::HTTP_BAD_REQUEST);
        }

        $article = $this->articleService->findOneBySlug($slug, $request->getLocale());
        if (!$article instanceof Article) {
            throw $this->createNotFoundException('Article not found !');
        }

        $user = $this->portalUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
        }

        $summary = $this->articleReactionService->toggleReaction($article, $emoji, $user);

        return new JsonResponse($summary);
    }

    /**
     * @param list<Article> $articles
     *
     * @return array<int, array{counts: array<string, int>, userReactions: list<string>}>
     */
    private function buildReactionSummaries(array $articles): array
    {
        return $this->articleReactionService->getSummariesForArticles($articles, $this->portalUser());
    }
}
