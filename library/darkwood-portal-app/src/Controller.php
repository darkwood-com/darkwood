<?php

declare(strict_types=1);

namespace App;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Twig\Environment;

use function count;
use function in_array;
use function is_int;

final readonly class Controller
{
    private const array LANGS = ['fr', 'en', 'de'];
    private const array THEMES = ['original', 'light', 'dark', 'sepia'];

    public function __construct(private Library $library, private Sync $sync, private Environment $twig, private LocaleAwareInterface $translator) {}

    #[Route('/_nativella/event', methods: ['POST'])]
    public function event(): Response
    {
        return new Response('', 204);
    }

    #[Route('/image/{key}', requirements: ['key' => '[a-f0-9]{64}'], methods: ['GET'])]
    public function image(string $key): Response
    {
        $file = $this->library->image($key) ?? throw new NotFoundHttpException();

        return new Response($file['bytes'], 200, ['Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store']);
    }

    #[Route('/', name: 'home', methods: ['GET', 'POST'])]
    public function view(Request $request): Response
    {
        $query = $request->query;
        $locale = $this->library->preference('locale', 'fr');
        $theme = $this->library->preference('theme', 'original');
        $screen = $query->getString('view', 'home');
        $page = $query->getInt('page', 1);
        $id = $query->getString('id');
        if (!in_array($screen, ['home', 'blog', 'article', 'products', 'product', 'saved', 'settings'], true)
            || $page < 1 || $page > 16000 || ($id !== '' && !preg_match('/^[a-z0-9-]{1,50}$/D', $id))
            || ($screen === 'article' && !preg_match('/^[1-9][0-9]{0,9}$/D', $id))) {
            throw new NotFoundHttpException();
        }
        $data = $this->library->edition($locale);
        $route = '/?' . http_build_query(['view' => $screen, 'page' => $page, 'id' => $id]);
        if ($request->isMethod('POST')) {
            if ($request->headers->get('Sec-Fetch-Site') === 'cross-site'
                || !in_array($request->headers->get('Origin'), [null, 'null', 'php://localhost', 'https://php.localhost', 'http://php.localhost', $request->getSchemeAndHttpHost()], true)) {
                return new Response('', 403);
            }
            $post = $request->request;
            $action = $post->getString('action');
            if ($action === 'refresh') {
                try {
                    $this->sync->update($locale, $page, $screen === 'article' ? $id : null);
                    $route .= '&state=ok';
                } catch (Throwable) {
                    $route .= '&state=offline';
                }
            } elseif ($action === 'clear') {
                $this->library->clear();
                $route .= '&state=clear';
            } elseif ($action === 'star' && isset($data['articles'][$id])) {
                $this->library->star($id, $post->getString('on') === '1');
            } elseif ($action === 'locale' && in_array($post->getString('value'), self::LANGS, true)) {
                $this->library->set('locale', $post->getString('value'));
                $route = '/?view=home';
            } elseif ($action === 'theme' && in_array($post->getString('value'), self::THEMES, true)) {
                $this->library->set('theme', $post->getString('value'));
            } else {
                throw new BadRequestHttpException();
            }

            return new RedirectResponse($route, 303);
        }

        $request->setLocale($locale);
        $this->translator->setLocale($locale);
        $stars = $this->library->stars();
        $article = $data['articles'][$id] ?? null;
        $product = $data['products'][$id] ?? null;
        $ids = $screen === 'saved' ? $stars : ($data['pages'][$page] ?? []);
        $stories = [];
        foreach ($ids as $key) {
            if (isset($data['articles'][$key])) {
                $stories[] = $data['articles'][$key];
            }
        }
        $state = $query->getString('state');
        $refresh = !$state && !in_array($screen, ['settings', 'saved'], true)
            && (time() - $data['time'] > 900 || ($screen === 'article' && !$article) || ($screen === 'blog' && !isset($data['pages'][$page])));
        $body = $this->twig->render('portal.html.twig', ['data' => $data, 'locale' => $locale, 'theme' => $theme, 'screen' => $screen, 'page' => $page, 'article' => $article, 'product' => $product, 'stories' => $stories, 'stars' => $stars, 'route' => $route, 'state' => $state, 'refresh' => $refresh] + [
            'target' => $this->sync->target, 'languages' => self::LANGS, 'themes' => self::THEMES,
            'blocks' => $article ? $this->blocks($article, $data['articles']) : [],
            'next' => count($ids) === Sync::PAGE && $page < 16000,
        ]);

        return new Response($body, 200, [
            'Cache-Control' => 'no-store',
            'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    // Only structured local links and literal text reach Twig. Never render remote HTML or script.
    private function blocks(array $article, array $articles): array
    {
        $result = [];
        $body = str_replace("\r", '', $article['content']);
        $pattern = '~(\x60{3}darkwood-embed\h*\n[^\x60]*\x60{3}|!?\[[^\]\n]*\]\([^\s)]*\)|^\#{1,4} [^\n]+)~m';
        foreach (preg_split($pattern, $body, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$body] as $part) {
            if (str_starts_with($part, "\x60\x60\x60darkwood-embed")) {
                $embed = json_decode(substr($part, strpos($part, "\n") + 1, -3), true, 4);
                $key = $embed['id'] ?? null;
                if (($embed['type'] ?? null) === 'blog-article' && is_int($key) && in_array($key, $article['related'], true)) {
                    $result[] = ['kind' => 'link', 'href' => '/?view=article&id=' . $key, 'text' => $articles[$key]['title'] ?? 'Blog #' . $key];
                }

                continue;
            }
            if (preg_match('~^(!?)\[([^\]]*)\]\(([^)]+)\)$~D', $part, $m)) {
                $url = $m[3];
                if ($m[1]) {
                    $url = str_starts_with($url, '/') ? 'https://blog.darkwood.com' . $url : $url;
                    if (isset($article['files'][$url])) {
                        $result[] = ['kind' => 'image', 'key' => $article['files'][$url], 'text' => $m[2]];
                    }

                    continue;
                }
                foreach ($articles as $row) {
                    if ($row['url'] === $url) {
                        $url = '/?view=article&id=' . $row['id'];

                        break;
                    }
                }
                if (preg_match('~^/\?view=article&id=[1-9][0-9]{0,9}$~D', $url) || preg_match('~^https://[a-z0-9.-]+(?:/[^\\\\\s]*)?$~iD', $url)) {
                    $result[] = ['kind' => 'link', 'href' => $url, 'text' => $m[2]];
                } else {
                    $result[] = ['kind' => 'text', 'text' => $m[2]];
                }
            } elseif (str_starts_with($part, '#')) {
                $result[] = ['kind' => 'heading', 'text' => ltrim($part, '# ')];
            } else {
                $result[] = ['kind' => 'text', 'text' => $part];
            }
        }

        return $result;
    }
}
